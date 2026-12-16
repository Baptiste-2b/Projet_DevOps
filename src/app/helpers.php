<?php
declare(strict_types=1);

/** Échappe une valeur pour un affichage HTML sûr. */
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
