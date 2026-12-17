<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/lib/validation.php';

final class ValidationTest extends TestCase
{
    public function testInscriptionValideAcceptee(): void
    {
        $this->assertNull(validateRegistration('Alice', 'alice@example.com', 'motdepasse-solide', 'motdepasse-solide'));
    }

    public function testMotDePasseTropCourtRefuse(): void
    {
        // 7 caractères : doit être refusé tant que la politique impose au moins 8 caractères.
        $erreur = validateRegistration('Alice', 'alice@example.com', 'abc1234', 'abc1234');
        $this->assertNotNull($erreur, 'Un mot de passe de 7 caractères ne doit pas être accepté.');
        $this->assertStringContainsString('au moins', $erreur);
    }

    public function testConfirmationDifferenteRefusee(): void
    {
        $this->assertSame(
            'Les mots de passe ne correspondent pas.',
            validateRegistration('Alice', 'alice@example.com', 'motdepasse-solide', 'motdepasse-solide2')
        );
    }

    #[DataProvider('identitesInvalides')]
    public function testNomOuEmailInvalideRefuse(string $nom, string $email): void
    {
        $this->assertNotNull(validateRegistration($nom, $email, 'motdepasse-solide', 'motdepasse-solide'));
    }

    public static function identitesInvalides(): array
    {
        return [
            'nom vide' => ['', 'alice@example.com'],
            'nom trop long' => [str_repeat('a', 81), 'alice@example.com'],
            'email sans @' => ['Alice', 'alice.example.com'],
            'email vide' => ['Alice', ''],
        ];
    }

    public function testTacheValideAcceptee(): void
    {
        $this->assertNull(validateTask('Préparer la soutenance', ''));
    }

    public function testTacheSansTitreRefusee(): void
    {
        $this->assertNotNull(validateTask('', 'description'));
    }

    public function testDescriptionTropLongueRefusee(): void
    {
        $this->assertNotNull(validateTask('Titre', str_repeat('x', 5001)));
    }

    public function testStatutsDeTache(): void
    {
        $this->assertTrue(isValidTaskStatus('todo'));
        $this->assertTrue(isValidTaskStatus('done'));
        $this->assertFalse(isValidTaskStatus('archived'));
        $this->assertFalse(isValidTaskStatus(null));
        // Comparaison stricte : pas de conversion de type
        $this->assertFalse(isValidTaskStatus(0));
    }
}
