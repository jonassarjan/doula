-- Adds "Shared heritage / cultural background" (one per doula).
-- is_searchable = 0 hides an option from the public search dropdown.
CREATE TABLE `heritages` (
    `id`            TINYINT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `name`          VARCHAR(100)        NOT NULL,
    `sort_order`    TINYINT UNSIGNED    NOT NULL DEFAULT 0,
    `is_searchable` TINYINT(1)          NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `heritages` (`name`, `sort_order`, `is_searchable`) VALUES
('African / African diaspora',       1, 1),
('Asian',                            2, 1),
('European',                         3, 1),
('Indigenous',                       4, 1),
('Latin American / Hispanic',        5, 1),
('Middle Eastern / North African',   6, 1),
('Pacific Islander',                 7, 1),
('South Asian',                      8, 1),
('Southeast Asian',                  9, 1),
('Mixed / multicultural',           10, 1),
('Other',                           11, 0),
('Prefer not to say',               12, 0);

ALTER TABLE `doulas`
    ADD COLUMN `heritage_id` TINYINT UNSIGNED NULL AFTER `online_sessions`,
    ADD KEY `doulas_heritage_id_index` (`heritage_id`),
    ADD CONSTRAINT `fk_doulas_heritage`
        FOREIGN KEY (`heritage_id`) REFERENCES `heritages` (`id`) ON DELETE SET NULL;
