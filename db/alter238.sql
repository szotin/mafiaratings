-- How a tournament is entered - played on this site, seated by MWT, typed in by hand or imported
-- from another site - is now remembered in the lowest three bits of tournaments.flags, and it
-- decides what the tabs of its preparation are. See TOURNAMENT_SOURCE_* in include/constants.php.
--
-- Every tournament that exists already is read off what it carries: the id of the site its games
-- came from, or the flag that says its table was typed in rather than counted from games. The
-- typed-in table is set last on purpose: a tournament that has both an id somewhere and a table
-- of its own is one whose table was typed in.
--
-- The answer is asked on the new first tab of the preparation, and everything the rest of the tabs
-- are depends on it, so every tab that was there moved one place down. The scheme stays ahead of
-- the rules and of the hiding of the table, because taking a schema of a league on it replaces
-- both.
--
-- tournaments.preparation_stage remembers the tab a tournament was left on, so the stored numbers
-- move with the tabs, the way db/alter210.sql and db/alter211.sql moved them before. Everything
-- from 1 up moves one down; 0 is left alone, because it is also what the column holds for every
-- tournament whose preparation was never opened at all, and those belong on the first tab. A
-- tournament actually left on the scheme opens one step earlier instead, which costs nothing.
--
-- The registrations moved from tab 3 to tab 4, so the link in the new-registration email moved
-- with them - see include/languages/*/email/tournament_new_reg.php.

UPDATE tournaments SET flags = (flags & ~7) | 1 WHERE mwt_id IS NOT NULL AND mwt_id > 0;
UPDATE tournaments SET flags = (flags & ~7) | 3 WHERE imafia_id IS NOT NULL AND imafia_id > 0;
UPDATE tournaments SET flags = (flags & ~7) | 4 WHERE emo_id IS NOT NULL AND emo_id > 0;
UPDATE tournaments SET flags = (flags & ~7) | 2 WHERE (flags & 512) <> 0;

UPDATE tournaments SET preparation_stage = preparation_stage + 1 WHERE preparation_stage >= 1;
