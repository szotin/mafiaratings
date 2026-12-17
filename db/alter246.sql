-- Everybody's game features back to all of them entered.
--
-- What the referee is asked about at the start and at the end of a game - the arrangement,
-- the checks, the best move, the voting, the nominating, whether anybody was left on record -
-- is kept against their account and used for every game they open after it. It used to be
-- written at the end of every saved game from the letters of the game itself, which is not an
-- answer to the question: a game imported from another site carries that site's letters,
-- always "ldutfe", so whoever imported one was left with almost everything unticked, and a
-- letter a game happened to have nothing to put under was lost from the account with it.
--
-- Nothing can tell a reduced set that somebody meant from one that was done to them, so they
-- all go back to everything and are asked again. From now on only the referee's own answer is
-- written - see the features op of api/ops/game.php.
--
-- 573439 = GAME_FEATURE_MASK_ALL, as include/game.php defines it.
UPDATE game_settings SET feature_flags = 573439;

-- The "video streaming games" switch is gone. A table that has its OBS scenes switched by the
-- phase of the game is on a stream by the same token, and that is what says so now - see
-- stream_table_switches_scenes() in include/stream.php. The bits it used to be kept in are
-- cleared so that nothing is left standing in them.
--
-- 1024 = EVENT_FLAG_STREAMING, 16777216 = TOURNAMENT_FLAG_STREAMING.
UPDATE events SET flags = flags & ~1024 WHERE (flags & 1024) <> 0;
UPDATE tournaments SET flags = flags & ~16777216 WHERE (flags & 16777216) <> 0;
