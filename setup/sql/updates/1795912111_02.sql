-- the former AzerothCore auth mode (3) is the realm mode (1) now
UPDATE `aowow_config` SET `value` = '1' WHERE `key` = 'acc_auth_mode' AND `value` = '3';
