-- The place a registration holds in its table on the preparation of a tournament - the numbered
-- rows of the players and of the referees, counted from 1. A person added on an empty row of the
-- scheme is put on that row; one without a place takes the first free one in the order of
-- registration, which is where every registration that exists already stays. See
-- tournament_reg_places() in include/tournament.php.
--
-- Two columns, because one person can be a referee and a player of the same tournament, each in
-- a table and on a row of its own.

ALTER TABLE tournament_regs ADD COLUMN player_slot INT NULL DEFAULT NULL, ADD COLUMN referee_slot INT NULL DEFAULT NULL;
