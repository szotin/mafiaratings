<?php

// What happened in a game that the town's chances may turn on: the bits of games.situations, worked out of the
// deaths of the game when it is saved (Game::save()) - who left the table, how and in which round. The page of
// the town wins (include/town_wins_view.php) counts how often the town won after each.
//
// A round is the night and then the day of the same number: night 0, the arrangement, then day 0; night 1, the
// first shooting, then day 1, and so on. Who is at the table when a day votes is the ten less everybody gone
// before: in the earlier rounds, or in the night of the same round, or sent away by the referee in it.
define('SITUATION_BROKEN_0_RED', 0x0001);      // one voted out in day 0, a red one
define('SITUATION_BROKEN_0_BLACK', 0x0002);    // one voted out in day 0, a black one
define('SITUATION_KILLED_0_REDS', 0x0004);     // two killed all in day 0, both red
define('SITUATION_KILLED_0_MIXED', 0x0008);    // two killed all in day 0, a red one and a black one
define('SITUATION_KILLED_0_BLACKS', 0x0010);   // two killed all in day 0, both black
define('SITUATION_SHERIFF_NIGHT_1', 0x0020);   // the sheriff shot in night 1
define('SITUATION_SELF_NIGHT_1', 0x0040);      // the mafia shot one of its own in night 1
define('SITUATION_SELF_LATER', 0x0080);        // the mafia shot one of its own in a later night
define('SITUATION_MISS_NIGHT_1', 0x0100);      // nobody killed in night 1
define('SITUATION_MISS_LATER', 0x0200);        // nobody killed in a later night
define('SITUATION_OUT_9_CIVILIAN', 0x0400);    // one voted out with nine at the table, a civilian
define('SITUATION_OUT_9_BLACK', 0x0800);       // one voted out with nine at the table, a black one
define('SITUATION_OUT_9_SHERIFF', 0x1000);     // one voted out with nine at the table, the sheriff
define('SITUATION_KILLED_3_AT_9', 0x2000);     // three killed all with nine at the table
define('SITUATION_KILLED_4', 0x4000);          // four killed all, in any round
define('SITUATION_KILLED_2_AT_4', 0x8000);     // two killed all with four at the table
define('SITUATION_KILLED_0', 0x10000);         // two or more killed all in day 0, whoever they were
define('SITUATION_SHERIFF_AT_9', 0x20000);     // the sheriff shot in night 1 and nine at the table in day 1

// The situations of the game $data - its json - with the features $feature_flags. Only what its deaths tell: the
// game needs the deaths with their rounds and types (GAME_FEATURE_FLAG_DEATH, _ROUND, _TYPE); where only the
// first night is entered (GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY), only the situations of night 1. NULL for a
// game with no deaths entered: nothing is known of it.
function game_situations($data, $feature_flags)
{
	$death_flags = GAME_FEATURE_FLAG_DEATH | GAME_FEATURE_FLAG_DEATH_ROUND | GAME_FEATURE_FLAG_DEATH_TYPE;
	if (($feature_flags & $death_flags) != $death_flags || !isset($data->players) || !is_array($data->players))
	{
		return NULL;
	}
	$first_night_only = ($feature_flags & GAME_FEATURE_FLAG_DEATH_FIRST_NIGHT_ONLY) != 0;

	// the deaths: who, in which round, how
	$deaths = array();
	$last_round = -1;
	$blacks = 0;
	foreach ($data->players as $player)
	{
		if (isset($player->role) && ($player->role == 'maf' || $player->role == 'don'))
		{
			++$blacks;
		}
		if (!isset($player->death) || !is_object($player->death) || !isset($player->death->type) || !isset($player->death->round))
		{
			continue;
		}
		$role = isset($player->role) ? $player->role : 'civ';
		$death = new stdClass();
		$death->round = (int)$player->death->round;
		$death->type = $player->death->type;
		$death->black = ($role == 'maf' || $role == 'don');
		$death->sheriff = ($role == 'sheriff');
		$deaths[] = $death;
		$last_round = max($last_round, $death->round);
	}

	$situations = 0;

	// the nights: who the mafia shot, if anybody
	for ($night = 1; $night <= max(1, $last_round); ++$night)
	{
		if ($night > 1 && $first_night_only)
		{
			break; // the later nights are not entered
		}
		$killed = 0;
		$happened = ($night == 1 && $first_night_only);
		foreach ($deaths as $death)
		{
			if ($death->round == $night && $death->type == 'night')
			{
				++$killed;
				if ($death->sheriff && $night == 1)
				{
					$situations |= SITUATION_SHERIFF_NIGHT_1;
				}
				if ($death->black && black_after($deaths, $blacks, $night))
				{
					$situations |= ($night == 1 ? SITUATION_SELF_NIGHT_1 : SITUATION_SELF_LATER);
				}
			}
			// The night was there when the game went on after it: somebody left the table in its day or later.
			// A night with nobody killed does not end the game, so a missed one always has a day after it.
			if ($death->round > $night || ($death->round == $night && $death->type != 'night'))
			{
				$happened = true;
			}
		}
		if ($killed == 0 && $happened)
		{
			$situations |= ($night == 1 ? SITUATION_MISS_NIGHT_1 : SITUATION_MISS_LATER);
		}
	}

	if ($first_night_only)
	{
		return $situations;
	}

	// the days: how many were voted out, of how many at the table
	for ($day = 0; $day <= $last_round; ++$day)
	{
		$out = array();
		$gone = 0;
		foreach ($deaths as $death)
		{
			if ($death->round == $day && $death->type == 'day')
			{
				$out[] = $death;
			}
			else if ($death->round <= $day)
			{
				++$gone; // in an earlier round, or in this one before its voting: its night, or the referee
			}
		}
		$count = count($out);
		$alive = 10 - $gone;
		if ($day == 1 && $alive == 9 && ($situations & SITUATION_SHERIFF_NIGHT_1) != 0)
		{
			$situations |= SITUATION_SHERIFF_AT_9; // whether three are killed all in it or not
		}
		if ($count == 0)
		{
			continue;
		}
		$blacks = 0;
		foreach ($out as $death)
		{
			if ($death->black)
			{
				++$blacks;
			}
		}

		if ($day == 0)
		{
			if ($count == 1)
			{
				$situations |= ($blacks > 0 ? SITUATION_BROKEN_0_BLACK : SITUATION_BROKEN_0_RED);
			}
			else if ($count == 2)
			{
				$situations |= ($blacks == 0 ? SITUATION_KILLED_0_REDS : ($blacks == 1 ? SITUATION_KILLED_0_MIXED : SITUATION_KILLED_0_BLACKS));
			}
			if ($count >= 2)
			{
				$situations |= SITUATION_KILLED_0;
			}
		}
		if ($alive == 9 && $count == 1)
		{
			$situations |= ($out[0]->black ? SITUATION_OUT_9_BLACK : ($out[0]->sheriff ? SITUATION_OUT_9_SHERIFF : SITUATION_OUT_9_CIVILIAN));
		}
		if ($alive == 9 && $count == 3)
		{
			$situations |= SITUATION_KILLED_3_AT_9;
		}
		if ($count == 4)
		{
			$situations |= SITUATION_KILLED_4;
		}
		if ($alive == 4 && $count == 2)
		{
			$situations |= SITUATION_KILLED_2_AT_4;
		}
	}
	return $situations;
}

// Whether a black player is still at the table after night $night of the game with $deaths and $blacks black
// players. The last black one with a night death is not shot by the mafia, there being nobody left to shoot: that
// is how some games mark the end of the game - the last mafioso voted out on the last day, or leaving the table -
// so it is no self-shot.
function black_after($deaths, $blacks, $night)
{
	foreach ($deaths as $death)
	{
		if ($death->black && ($death->round < $night || ($death->round == $night && $death->type == 'night')))
		{
			--$blacks;
		}
	}
	return $blacks > 0;
}

?>
