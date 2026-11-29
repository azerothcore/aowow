-- AzerothCore has no spell_learn_spell table in its world DB, so aowow keeps the data in its own DB
DROP TABLE IF EXISTS `aowow_spell_learn_spell`;
CREATE TABLE `aowow_spell_learn_spell` (
  `entry` mediumint unsigned NOT NULL DEFAULT 0,
  `SpellID` mediumint unsigned NOT NULL DEFAULT 0,
  `Active` tinyint unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`entry`, `SpellID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `aowow_spell_learn_spell` VALUES (53428,53341,1),(53428,53343,1),(17002,24867,0),(24866,24864,0),(33872,47179,0),(33873,47180,0),(33943,34090,1),(58984,21009,1);
