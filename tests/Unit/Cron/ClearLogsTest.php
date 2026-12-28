<?php

namespace App\Tests\Unit\Cron;

use App\Repository\LogRepository;
use App\Repository\MeasureRepository;

/** « Vider les logs » (page Logs) : chaque bloc est vidé en entier, sans toucher aux deux autres. */
final class ClearLogsTest extends CronTestCase
{
    public function testEachBlockIsClearedAlone(): void
    {
        $this->db->executeStatement('DROP TABLE IF EXISTS data_changement_eau');
        $this->db->executeStatement('CREATE TABLE data_changement_eau (id INTEGER PRIMARY KEY, created_at TEXT DEFAULT CURRENT_TIMESTAMP, value REAL)');
        $logs = new LogRepository($this->db);
        $measures = new MeasureRepository($this->db);
        for ($i = 0; $i < 60; $i++) { // plus que les 50 lignes affichées
            $logs->log("ligne $i");
        }
        $logs->logMail('Sujet', 'Corps');
        $measures->add(MeasureRepository::WATER_CHANGES, 20.0);

        self::assertSame(60, $logs->clear());
        self::assertSame([0, 1, 1], $this->counts());
        self::assertSame(1, $measures->clearWaterChanges());
        self::assertSame([0, 1, 0], $this->counts());
        self::assertSame(1, $logs->clearMails());
        self::assertSame([0, 0, 0], $this->counts());
    }

    /** @return list<int> journal, mails, changements d'eau */
    private function counts(): array
    {
        return array_map(fn(string $t) => (int)$this->db->fetchOne("SELECT count(*) FROM $t"), ['log', 'log_mail', 'data_changement_eau']);
    }
}
