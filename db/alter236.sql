-- An object keeps up to sixteen icons and one of them is current. The icon column says which:
-- NULL - the object has no picture at all; 0 - the picture is the file <id>.png; 1 to 15 - the
-- file <id>-<n>.png. The other files of the set sit beside it under the same names, and which of
-- the sixteen exist is read off the disk, not out of the database.
--
-- It takes the place of the three flag bits that used to hold a version of the one picture an
-- object could have. Those bits were never a set - they were a cache buster, counting 1..7 and
-- round again, needed only because an upload overwrote the file in place. A new picture now goes
-- to a slot of its own, so the browser is given a name it has not seen, and the version with it.
--
-- The bits are freed here for every object. The ones in club_regs, event_regs and
-- tournament_regs - the custom picture of a player in a competition - are left as they are and
-- freed by the one-off script that converts those pictures: their files are still named
-- <user_id>-c<club_id>.png and the like, and the script needs the bits to know which rows have a
-- picture at all while it renames them into the player's own set.

ALTER TABLE clubs ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE leagues ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE tournaments ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE series ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE events ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE addresses ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE photo_albums ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE users ADD COLUMN icon int DEFAULT NULL;

ALTER TABLE club_regs ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE event_regs ADD COLUMN icon int DEFAULT NULL;
ALTER TABLE tournament_regs ADD COLUMN icon int DEFAULT NULL;

-- Whatever picture an object has today is the file <id>.png, which is slot 0. A version of zero
-- meant there was no picture, and that stays NULL.
UPDATE clubs SET icon = 0 WHERE (flags & 14) <> 0;
UPDATE leagues SET icon = 0 WHERE (flags & 14) <> 0;
UPDATE tournaments SET icon = 0 WHERE (flags & 7) <> 0;
UPDATE series SET icon = 0 WHERE (flags & 7) <> 0;
UPDATE events SET icon = 0 WHERE (flags & 448) <> 0;
UPDATE addresses SET icon = 0 WHERE (flags & 28) <> 0;
UPDATE photo_albums SET icon = 0 WHERE (flags & 7) <> 0;
UPDATE users SET icon = 0 WHERE (flags & 14336) <> 0;

-- And the bits are free.
UPDATE clubs SET flags = flags & ~14;
UPDATE leagues SET flags = flags & ~14;
UPDATE tournaments SET flags = flags & ~7;
UPDATE series SET flags = flags & ~7;
UPDATE events SET flags = flags & ~448;
UPDATE addresses SET flags = flags & ~28;
UPDATE photo_albums SET flags = flags & ~7;
UPDATE users SET flags = flags & ~14336;
