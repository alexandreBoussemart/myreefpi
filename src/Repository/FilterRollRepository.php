<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Rouleau de papier du filtre (table filter_roll, une ligne) : avances et secondes de moteur depuis la pose du rouleau,
 * longueur d'un rouleau neuf (m, 28 par défaut) et vitesse du papier (cm par seconde de moteur, 0 = à calibrer).
 * Historique des avances : table filter_advance (une ligne par avance, indépendante du journal).
 * @phpstan-type Roll array{changed_at: ?string, advances: int, motor_seconds: float, length_m: float, cm_per_s: float}
 */
class FilterRollRepository
{
    public const DEFAULT_LENGTH_M = 28.0;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return Roll */
    public function get(): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM `filter_roll` WHERE `id` = 1') ?: [];

        return [
            'changed_at' => isset($row['changed_at']) ? (string)$row['changed_at'] : null,
            'advances' => (int)($row['advances'] ?? 0),
            'motor_seconds' => (float)($row['motor_seconds'] ?? 0),
            'length_m' => (float)($row['length_m'] ?? self::DEFAULT_LENGTH_M),
            'cm_per_s' => (float)($row['cm_per_s'] ?? 0),
        ];
    }

    /** Une avance de $seconds secondes de moteur ; $step = n° de l'avance automatique, null = manuelle. */
    public function addAdvance(float $seconds, ?int $step = null): void
    {
        $this->db->insert('filter_advance', ['created_at' => date('Y-m-d H:i:s'), 'step' => $step, 'seconds' => round($seconds, 1)]);
        $this->ensure();
        $this->db->executeStatement('UPDATE `filter_roll` SET `advances` = `advances` + 1, `motor_seconds` = `motor_seconds` + ? WHERE `id` = 1', [round($seconds, 1)]);
    }

    /**
     * Dernières avances, de la plus récente à la plus ancienne.
     * @return list<array{created_at: string, step: ?int, seconds: float}>
     */
    public function advances(int $limit = 10): array
    {
        return array_map(
            fn(array $r) => ['created_at' => (string)$r['created_at'], 'step' => $r['step'] === null ? null : (int)$r['step'], 'seconds' => (float)$r['seconds']],
            $this->db->fetchAllAssociative('SELECT `created_at`, `step`, `seconds` FROM `filter_advance` ORDER BY `id` DESC LIMIT ' . max(1, $limit))
        );
    }

    public function countAdvancesSince(\DateTimeInterface $since): int
    {
        return (int)$this->db->fetchOne('SELECT count(*) FROM `filter_advance` WHERE `created_at` >= ?', [$since->format('Y-m-d H:i:s')]);
    }

    public function purgeAdvancesOlderThan(\DateTimeInterface $limit): int
    {
        return (int)$this->db->executeStatement('DELETE FROM `filter_advance` WHERE `created_at` < ?', [$limit->format('Y-m-d H:i:s')]);
    }

    /** Papier déroulé hors avance (calibrage). */
    public function addSeconds(float $seconds): void
    {
        $this->ensure();
        $this->db->executeStatement('UPDATE `filter_roll` SET `motor_seconds` = `motor_seconds` + ? WHERE `id` = 1', [round($seconds, 1)]);
    }

    public function saveLength(float $lengthM): void
    {
        $this->upsert(['length_m' => $lengthM]);
    }

    /** Vitesse du papier (cm par seconde de moteur). */
    public function setSpeed(float $cmPerSecond): void
    {
        $this->upsert(['cm_per_s' => round($cmPerSecond, 3)]);
    }

    /** Rouleau neuf posé : compteurs remis à 0. */
    public function change(): void
    {
        $this->upsert(['changed_at' => date('Y-m-d H:i:s'), 'advances' => 0, 'motor_seconds' => 0]);
    }

    private function ensure(): void
    {
        if (!$this->db->fetchOne('SELECT 1 FROM `filter_roll` WHERE `id` = 1')) {
            $this->db->insert('filter_roll', ['id' => 1]);
        }
    }

    /** @param array<string, mixed> $values */
    private function upsert(array $values): void
    {
        $this->ensure();
        $this->db->update('filter_roll', $values, ['id' => 1]);
    }
}
