-- Avances du filtre à rouleau dans leur propre table (lues jusqu'ici dans `log` : perdues quand on vide le journal).
-- step : n° de l'avance automatique (1 à 3), NULL = avance manuelle. Avances encore dans le journal reprises une seule fois.
CREATE TABLE IF NOT EXISTS `filter_advance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `created_at` DATETIME NOT NULL,
  `step` TINYINT UNSIGNED NULL,
  `seconds` DECIMAL(6,1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_filter_advance_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO `filter_advance` (`created_at`, `step`, `seconds`)
SELECT `created_at`,
       NULLIF(REGEXP_REPLACE(`message`, '^.*avance (du papier ([0-9])/.*|manuelle.*)$', '\\2'), ''),
       REPLACE(REGEXP_REPLACE(`message`, '^.*\\(([0-9]+(,[0-9]+)?) s\\).*$', '\\1'), ',', '.')
FROM `log`
WHERE `message` REGEXP '^Filtre à rouleau - avance (du papier [0-9]/[0-9]|manuelle du papier) \\([0-9]+(,[0-9]+)? s\\)'
  AND NOT EXISTS (SELECT 1 FROM `filter_advance`)
ORDER BY `id`;
