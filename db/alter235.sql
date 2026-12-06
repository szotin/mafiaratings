-- The flags of the game settings above 0x1f are left over from before these settings were what
-- they are now (values like 12640 = 0x3160): nothing has read them since, and api/ops/game.php
-- only carried them along. 0x20 is now GAME_SETTINGS_SINGLE_VOTE_DAY0, so they are cleared, or the
-- referees who have them would find the first vote of day 0 marking only the voter for no reason.
-- 0x1 is kept: see GAME_SETTINGS_SIMPLIFIED_CLIENT in include/constants.php.
UPDATE game_settings SET flags = flags & 0x1f WHERE flags > 0x1f;
