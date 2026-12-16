<?php
declare(strict_types=1);

use App\Services\TaskValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests de App\Services\TaskValidator en mode partiel (modification d'une tâche) :
 * titre, description et importance se valident sans base de données.
 */
final class TaskValidatorTest extends TestCase
{
    public function testModificationValideEstNormalisee(): void
    {
        $validator = new TaskValidator();
        $data = $validator->validate(['title' => '  Préparer la démo  ', 'description' => '   ', 'priority' => 'high'], true);

        $this->assertFalse($validator->fails());
        $this->assertSame('Préparer la démo', $data['title']);
        $this->assertNull($data['description'], 'Une description vide devient null.');
        $this->assertSame('high', $data['priority']);
    }

    public function testTitreVideRefuse(): void
    {
        $validator = new TaskValidator();
        $validator->validate(['title' => '   '], true);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('title', $validator->errors());
    }

    public function testTitreTropLongRefuse(): void
    {
        $validator = new TaskValidator();
        $validator->validate(['title' => str_repeat('é', 256)], true);

        $this->assertArrayHasKey('title', $validator->errors(), 'La limite se compte en caractères, pas en octets.');
    }

    public function testImportanceInconnueRefusee(): void
    {
        $validator = new TaskValidator();
        $validator->validate(['priority' => 'critique'], true);

        $this->assertArrayHasKey('priority', $validator->errors());
    }

    public function testImportanceVideDevientLaValeurParDefaut(): void
    {
        $data = (new TaskValidator())->validate(['priority' => ''], true);

        $this->assertSame('medium', $data['priority']);
    }

    public function testSeulsLesChampsPresentsSontValides(): void
    {
        $data = (new TaskValidator())->validate(['description' => 'Nouvelle description'], true);

        $this->assertSame(['description' => 'Nouvelle description'], $data);
    }

    #[DataProvider('identifiants')]
    public function testConversionDesIdentifiants(mixed $entree, ?int $attendu): void
    {
        $this->assertSame($attendu, TaskValidator::toId($entree));
    }

    public static function identifiants(): array
    {
        return [
            'entier positif' => [12, 12],
            'texte numérique' => ['12', 12],
            'zéro' => [0, null],
            'négatif' => [-3, null],
            'zéro en tête' => ['012', null],
            'texte' => ['abc', null],
            'décimal' => ['1.5', null],
            'null' => [null, null],
        ];
    }
}
