# Deploie une version de l'image sur la machine cible (PC Windows + Docker Desktop).
# Appele par le workflow reutilisable .github/workflows/deploy.yml (runner self-hosted),
# donc par : la CI (staging sur PR, prod sur main), la release et le rollback.
#
#   .\scripts\deploy.ps1 -Tag v1.0.0 -Target prod
#
# Etapes : pull de l'image -> docker compose up --wait -> verification /health
# (statut, base, version) et de l'image reellement lancee. Si la verification
# echoue, retour automatique a la version precedente, puis echec du job.
#
# Fichier volontairement en ASCII : Windows PowerShell 5.1 lit les .ps1 sans BOM
# en ANSI, et certains caracteres UTF-8 y casseraient l'analyse du script.
param(
    [Parameter(Mandatory = $true)][string]$Tag,
    [ValidateSet('prod', 'staging')][string]$Target = 'prod',
    [string]$Image = 'ghcr.io/baptiste-2b/projet_devops',
    [switch]$SkipPull  # tests locaux avec une image non publiee
)

# On controle nous-memes les codes de retour de docker (stderr n'est pas une erreur).
$ErrorActionPreference = 'Continue'

$ports = @{ prod = 8000; staging = 8001 }
$port = $ports[$Target]
$project = "projet-devops-$Target"
$composeFile = Join-Path $PSScriptRoot '..\deploy\docker-compose.prod.yml'
$stateDir = Join-Path $env:USERPROFILE '.projet-devops'
$stateFile = Join-Path $stateDir "$Target.tag"
$historyFile = Join-Path $stateDir "$Target.history.log"

if (-not $env:DB_PASSWORD) {
    Write-Host '::error::DB_PASSWORD absent : creez le secret GitHub DB_PASSWORD.'
    exit 1
}
if ($Tag -notmatch '^(v\d+\.\d+\.\d+|sha-[0-9a-f]{7,40})$') {
    Write-Host "::error::Version invalide '$Tag' (attendu : v1.2.3 ou sha-abc1234)."
    exit 1
}
New-Item -ItemType Directory -Force -Path $stateDir | Out-Null
$previous = $null
if (Test-Path $stateFile) { $previous = (Get-Content $stateFile -Raw).Trim() }

# Version de schema minimale : la v2 (MVC) a supprime des colonnes de la v1.
# Une image plus ancienne casserait l'application, meme avec /health au vert.
$minSchema = 2
$schemaLabel = 'org.taskflow.schema-version'

# Copie Windows (avec /) d'un chemin, comprise par Git Bash
function ConvertTo-BashPath([string]$Path) { return ($Path -replace '\\', '/') }

function Test-SchemaCompatible {
    param([string]$Version)
    $found = (& docker image inspect --format "{{ index .Config.Labels \`"$schemaLabel\`" }}" "${Image}:$Version" 2>$null)
    if ($LASTEXITCODE -ne 0) {
        Write-Host "::error::Image ${Image}:$Version introuvable sur la machine."
        return $false
    }
    $schema = 0
    if (-not [int]::TryParse("$found".Trim(), [ref]$schema) -or $schema -lt $minSchema) {
        $label = if ("$found".Trim()) { "le schema $found" } else { 'un schema non declare (image anterieure a la v2.0.0)' }
        Write-Host "::error::$Version attend $label, incompatible avec la base actuelle (schema $minSchema). Revenir avant la v2.0.0 demande de restaurer une sauvegarde : voir docs/exploitation.md."
        return $false
    }
    return $true
}

function Backup-Database {
    # Sauvegarde avant deploiement (prod uniquement), seulement si la base existe deja
    $db = (& docker ps -q --filter "label=com.docker.compose.project=$project" --filter 'label=com.docker.compose.service=db')
    if (-not $db) { Write-Host 'Pas encore de base : pas de sauvegarde avant ce premier deploiement.'; return $true }
    $bash = 'C:\Program Files\Git\bin\bash.exe'
    $env:PROJECT = $project
    $env:BACKUP_DIR = ConvertTo-BashPath (Join-Path $stateDir 'backups\pre-deploy')
    $env:KEEP = '10'
    & $bash (ConvertTo-BashPath (Join-Path $PSScriptRoot 'backup.sh')) | Out-Host
    $ok = ($LASTEXITCODE -eq 0)
    Remove-Item Env:PROJECT, Env:BACKUP_DIR, Env:KEEP
    return $ok
}

function Invoke-Compose {
    param([string[]]$ComposeArgs)
    # Out-Host : la sortie de docker ne doit pas se meler a la valeur de retour
    & docker compose --progress plain -p $project -f $composeFile @ComposeArgs | Out-Host
    return ($LASTEXITCODE -eq 0)
}

function Start-Version {
    param([string]$Version)
    $env:APP_IMAGE = "${Image}:$Version"
    $env:APP_TAG = $Version
    $env:APP_PORT = "$port"
    Write-Host "==> $Target : deploiement de $($env:APP_IMAGE) sur le port $port"
    if (-not $SkipPull) {
        if (-not (Invoke-Compose @('pull', '--quiet', 'web'))) { return $false }
    }
    if (-not (Test-SchemaCompatible $Version)) { return $false }
    return (Invoke-Compose @('up', '-d', '--no-build', '--wait', '--wait-timeout', '90'))
}

function Test-Deployment {
    param([string]$Version)
    $url = "http://localhost:$port/health"
    for ($i = 1; $i -le 10; $i++) {
        try {
            $health = Invoke-RestMethod -Uri $url -TimeoutSec 3
            if ($health.status -eq 'ok' -and $health.database -eq 'ok' -and $health.version -eq $Version) {
                # L'image qui tourne est-elle bien celle demandee ?
                $container = (& docker compose -p $project -f $composeFile ps -q web)
                $running = (& docker inspect --format '{{.Image}}' $container)
                $expected = (& docker image inspect --format '{{.Id}}' "${Image}:$Version")
                if ($running -eq $expected) {
                    Write-Host "OK : $url -> status=ok database=ok version=$($health.version)"
                    return $true
                }
                Write-Host "Image en cours ($running) differente de l'image attendue ($expected)"
            }
        } catch {
            Write-Host "Tentative $i/10 : /health pas encore pret ($($_.Exception.Message))"
        }
        Start-Sleep -Seconds 2
    }
    return $false
}

$started = Get-Date

# 1. Controles AVANT de toucher a quoi que ce soit : image disponible et schema compatible
$env:APP_IMAGE = "${Image}:$Tag"; $env:APP_TAG = $Tag; $env:APP_PORT = "$port"
if (-not $SkipPull) {
    if (-not (Invoke-Compose @('pull', '--quiet', 'web'))) { Write-Host "::error::Impossible de recuperer ${Image}:$Tag."; exit 1 }
}
if (-not (Test-SchemaCompatible $Tag)) { Write-Host "Rien n'a ete modifie : $Target reste sur $previous."; exit 1 }

# 2. Sauvegarde de la base de prod avant toute migration
if ($Target -eq 'prod' -and -not (Backup-Database)) {
    Write-Host "::error::Sauvegarde avant deploiement en echec : deploiement annule, $Target reste sur $previous."
    exit 1
}

# 3. Deploiement, puis verification /health (et retour automatique si echec)
$ok = (Start-Version $Tag) -and (Test-Deployment $Tag)
$elapsed = [int]((Get-Date) - $started).TotalSeconds

if ($ok) {
    Set-Content -Path $stateFile -Value $Tag -Encoding ascii
    Add-Content -Path $historyFile -Value "$(Get-Date -Format s) $Tag (precedente : $previous)" -Encoding ascii
    Write-Host "Deploiement $Target termine en $elapsed s : $Tag (precedente : $previous)"
    exit 0
}

Write-Host "::error::Echec de la verification post-deploiement de $Tag sur $Target."
& docker compose -p $project -f $composeFile logs --tail 30 web
if ($previous -and $previous -ne $Tag) {
    Write-Host "==> Retour automatique a la version precedente : $previous"
    if ((Start-Version $previous) -and (Test-Deployment $previous)) {
        Write-Host "::warning::$Target est revenu sur $previous. La version $Tag n'est PAS deployee."
    } else {
        Write-Host "::error::Le retour a $previous a aussi echoue : intervention manuelle necessaire."
    }
}
exit 1
