<?php

require_once '../include/page_base.php';
require_once '../include/user.php';
require_once '../include/league_criteria.php';

initiate_session();

// A club added to a league from the side of the league. Its managers add any club: the ones that do
// not meet the conditions of the league (include/league_criteria.php) are offered too, apart. A
// manager of a club adds their own club, if the league lets clubs join by themselves and the club
// meets its conditions.
try
{
	if (!isset($_REQUEST['league_id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('league')));
	}
	$league_id = (int)$_REQUEST['league_id'];

	list($name) = Db::record(get_label('league'), 'SELECT n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
	$is_manager = is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id);
	$criteria = LeagueCriteria::load($league_id);
	if (!$is_manager && !$criteria->self_join)
	{
		throw new FatalExc(get_label('Only the managers of [0] add clubs to it.', $name));
	}

	dialog_title(get_label('Add club'));

	// Whether each club meets the conditions, asked of the database for all of them at once.
	$fits = array();
	$failing = array();
	$query = new DbQuery(
		'SELECT c.id, nc.name, ' . $criteria->sql('c') . ' FROM clubs c' .
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
			' WHERE (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0 AND c.id NOT IN (SELECT club_id FROM league_clubs WHERE league_id = ?)' .
			' ORDER BY nc.name', $league_id);
	while ($row = $query->next())
	{
		list($club_id, $club_name, $fit) = $row;
		$option = '<option value="' . (int)$club_id . '">' . $club_name . '</option>';
		if ($fit)
		{
			if ($is_manager || is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
			{
				$fits[] = $option;
			}
		}
		else if ($is_manager)
		{
			$failing[] = $option;
		}
	}
	if (count($fits) + count($failing) == 0)
	{
		throw new FatalExc(get_label('There is no clubs you can add to [0]', $name));
	}

	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="120"><label for="form-club">' . get_label('Club') . ':</label></td><td><select id="form-club">';
	echo implode('', $fits);
	if (count($failing) > 0)
	{
		echo '<optgroup label="' . get_label('Do not meet the conditions of the league') . '">' . implode('', $failing) . '</optgroup>';
	}
	echo '</select></td></tr>';
	echo '</table>';

?>
	<script>
	function commit(onSuccess)
	{
		json.post("api/ops/league.php",
		{
			op: "add_club"
			, league_id: <?php echo $league_id; ?>
			, club_id: $("#form-club").val()
		},
		onSuccess);
	}
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>