-- What happened in a game that the town's chances may turn on - broken or killed all in day 0, the sheriff shot in
-- night 1, a miss, a self-shot, who was voted out with nine at the table, and so on - as the bits of a mask, for the
-- page of the red wins. Worked out of the deaths of the game when it is saved: see game_situations() in
-- include/red_wins.php. NULL where the deaths are not entered, and in the games saved before this column; the
-- one-off script recount_situations.php fills it for them.

ALTER TABLE games ADD COLUMN situations INT NULL;
