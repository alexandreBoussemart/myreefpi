<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Pompes doseuses : tables dosing_pump (3 pompes, débit calibré), dosing_schedule (créneaux) et dosing_log (historique).
 * @phpstan-type Pump array{id: int, relay: string, name: string, enabled: bool, flow_ml_s: ?float, calibrated_at: ?string, container_ml: int, remaining_ml: ?float, filled_at: ?string}
 * @phpstan-type Schedule array{id: int, pump_id: int, time: string, ml: float, days: string, enabled: bool}
 */
class DosingRepository
{
    /** volumes versés dans le bac (pas l'amorçage, le calibrage ni la vérification, qui vont dans l'éprouvette) */
    public const DOSED_KINDS = ['auto', 'manuel'];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<int, Pump> */
    public function pumps(): array
    {
        $pumps = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM `dosing_pump` ORDER BY `id`') as $row) {
            $pumps[(int)$row['id']] = self::pump($row);
        }

        return $pumps;
    }

    /** @return Pump|null */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM `dosing_pump` WHERE `id` = ?', [$id]);

        return $row ? self::pump($row) : null;
    }

    public function savePump(int $id, string $name, bool $enabled): void
    {
        $this->db->update('dosing_pump', ['name' => $name, 'enabled' => (int)$enabled], ['id' => $id]);
    }

    public function setFlow(int $id, float $flowMlPerSecond): void
    {
        $this->db->update('dosing_pump', ['flow_ml_s' => $flowMlPerSecond, 'calibrated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    /** Bidon rempli : reste = capacité (ml). */
    public function fill(int $id, int $containerMl): void
    {
        $this->db->update('dosing_pump', ['container_ml' => $containerMl, 'remaining_ml' => $containerMl, 'filled_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    /** Suivi du bidon arrêté (reste inconnu). */
    public function untrack(int $id): void
    {
        $this->db->update('dosing_pump', ['remaining_ml' => null, 'filled_at' => null], ['id' => $id]);
    }

    /** ml tirés du bidon (dose, amorçage, calibrage, vérification) : déduits du reste s'il est suivi. */
    public function draw(int $id, float $ml): void
    {
        if ($ml > 0) {
            $this->db->executeStatement('UPDATE `dosing_pump` SET `remaining_ml` = `remaining_ml` - ? WHERE `id` = ? AND `remaining_ml` IS NOT NULL', [round($ml, 1), $id]);
        }
    }

    /** ml programmés par jour en moyenne (créneaux actifs, jours de la semaine cochés). */
    public function programmedPerDay(int $pumpId): float
    {
        $total = 0.0;
        foreach ($this->schedules($pumpId) as $s) {
            if ($s['enabled']) {
                $total += $s['ml'] * strlen($s['days']) / 7;
            }
        }

        return round($total, 1);
    }

    /** @return list<Schedule> créneaux, par pompe puis par heure */
    public function schedules(?int $pumpId = null): array
    {
        $rows = $pumpId === null
            ? $this->db->fetchAllAssociative('SELECT * FROM `dosing_schedule` ORDER BY `pump_id`, `time`')
            : $this->db->fetchAllAssociative('SELECT * FROM `dosing_schedule` WHERE `pump_id` = ? ORDER BY `time`', [$pumpId]);

        return array_map(static fn(array $r) => [
            'id' => (int)$r['id'],
            'pump_id' => (int)$r['pump_id'],
            'time' => (string)$r['time'],
            'ml' => (float)$r['ml'],
            'days' => (string)$r['days'],
            'enabled' => (bool)$r['enabled'],
        ], $rows);
    }

    /**
     * Remplace les créneaux d'une pompe.
     * @param list<array{time: string, ml: float, days: string, enabled: bool}> $schedules
     */
    public function replaceSchedules(int $pumpId, array $schedules): void
    {
        $this->db->transactional(function (Connection $db) use ($pumpId, $schedules) {
            $db->executeStatement('DELETE FROM `dosing_schedule` WHERE `pump_id` = ?', [$pumpId]);
            foreach ($schedules as $s) {
                $db->insert('dosing_schedule', ['pump_id' => $pumpId, 'time' => $s['time'], 'ml' => $s['ml'], 'days' => $s['days'], 'enabled' => (int)$s['enabled']]);
            }
        });
    }

    /** @return int numéro de la ligne */
    public function log(int $pumpId, string $kind, float $ml, float $seconds, bool $ok, string $message = '', ?int $scheduleId = null): int
    {
        $this->db->insert('dosing_log', [
            'pump_id' => $pumpId,
            'schedule_id' => $scheduleId,
            'created_at' => date('Y-m-d H:i:s'),
            'kind' => $kind,
            'ml' => round($ml, 1),
            'seconds' => round($seconds, 1),
            'ok' => (int)$ok,
            'message' => mb_substr($message, 0, 255),
        ]);

        return (int)$this->db->lastInsertId();
    }

    /** Résultat d'une dose inscrite avant son démarrage. */
    public function finishLog(int $id, float $seconds, bool $ok, string $message): void
    {
        $this->db->update('dosing_log', ['seconds' => round($seconds, 1), 'ok' => (int)$ok, 'message' => mb_substr($message, 0, 255)], ['id' => $id]);
    }

    public function deleteLog(int $id): void
    {
        $this->db->delete('dosing_log', ['id' => $id]);
    }

    /** Volume versé dans le bac par une pompe depuis le début de la journée de $day. */
    public function dosedOn(int $pumpId, \DateTimeInterface $day): float
    {
        return (float)$this->db->fetchOne(
            "SELECT COALESCE(SUM(`ml`), 0) FROM `dosing_log` WHERE `pump_id` = ? AND `ok` = 1 AND `kind` IN ('auto', 'manuel') AND `created_at` >= ? AND `created_at` <= ?",
            [$pumpId, $day->format('Y-m-d 00:00:00'), $day->format('Y-m-d 23:59:59')]
        );
    }

    /** Créneau déjà traité ce jour-là (dose versée ou refusée) : jamais deux fois. */
    public function scheduleHandledOn(int $scheduleId, \DateTimeInterface $day): bool
    {
        return (bool)$this->db->fetchOne(
            'SELECT 1 FROM `dosing_log` WHERE `schedule_id` = ? AND `created_at` >= ? AND `created_at` <= ? LIMIT 1',
            [$scheduleId, $day->format('Y-m-d 00:00:00'), $day->format('Y-m-d 23:59:59')]
        );
    }

    /** @return list<array<string, mixed>> dernières opérations */
    public function history(int $limit = 30): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT l.*, p.`name` FROM `dosing_log` l LEFT JOIN `dosing_pump` p ON p.`id` = l.`pump_id` ORDER BY l.`id` DESC LIMIT ' . max(1, $limit)
        );
    }

    /** ml versés (doses programmées et manuelles réussies) entre deux dates. */
    public function dosedBetween(int $pumpId, \DateTimeInterface $from, \DateTimeInterface $to): float
    {
        return (float)$this->db->fetchOne(
            "SELECT COALESCE(SUM(`ml`), 0) FROM `dosing_log` WHERE `pump_id` = ? AND `ok` = 1 AND `kind` IN ('auto', 'manuel') AND `created_at` >= ? AND `created_at` < ?",
            [$pumpId, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]
        );
    }

    /** @return array{tank_liters: float, ca_g_per_l: float, kh_g_per_l: float} réglages des conseils Balling */
    public function ballingSettings(): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM `dosing_balling` WHERE `id` = 1') ?: [];

        return [
            'tank_liters' => (float)($row['tank_liters'] ?? 0),
            'ca_g_per_l' => (float)($row['ca_g_per_l'] ?? 71.6),
            'kh_g_per_l' => (float)($row['kh_g_per_l'] ?? 84),
        ];
    }

    /** @param array{tank_liters: float, ca_g_per_l: float, kh_g_per_l: float} $settings */
    public function saveBallingSettings(array $settings): void
    {
        $values = $settings + ['updated_at' => date('Y-m-d H:i:s')];
        if ($this->db->update('dosing_balling', $values, ['id' => 1]) === 0 && !$this->db->fetchOne('SELECT 1 FROM `dosing_balling` WHERE `id` = 1')) {
            $this->db->insert('dosing_balling', ['id' => 1] + $values);
        }
    }

    /**
     * Volumes versés par jour et par pompe sur $days jours.
     * @return array<string, array<int, float>> jour (Y-m-d) => pompe => ml
     */
    public function dailyTotals(int $days = 7): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT substr(`created_at`, 1, 10) AS `day`, `pump_id`, SUM(`ml`) AS `ml` FROM `dosing_log`
             WHERE `ok` = 1 AND `kind` IN ('auto', 'manuel') AND `created_at` >= ? GROUP BY `day`, `pump_id`",
            [(new \DateTimeImmutable('-' . ($days - 1) . ' days'))->format('Y-m-d 00:00:00')]
        );
        $totals = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $totals[(new \DateTimeImmutable("-$i days"))->format('Y-m-d')] = [];
        }
        foreach ($rows as $r) {
            $totals[(string)$r['day']][(int)$r['pump_id']] = (float)$r['ml'];
        }

        return $totals;
    }

    /**
     * @param array<string, mixed> $row
     * @return Pump
     */
    private static function pump(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'relay' => (string)$row['relay'],
            'name' => (string)$row['name'],
            'enabled' => (bool)$row['enabled'],
            'flow_ml_s' => $row['flow_ml_s'] === null ? null : (float)$row['flow_ml_s'],
            'calibrated_at' => $row['calibrated_at'] === null ? null : (string)$row['calibrated_at'],
            'container_ml' => (int)($row['container_ml'] ?? 5000),
            'remaining_ml' => isset($row['remaining_ml']) ? (float)$row['remaining_ml'] : null,
            'filled_at' => isset($row['filled_at']) ? (string)$row['filled_at'] : null,
        ];
    }
}
