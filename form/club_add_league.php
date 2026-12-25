<?php

require_once '../include/page_base.php';
require_once '../include/user.php';
require_once '../include/league_criteria.php';

initiate_session();

// A manager of a club adds it to a league - the counterpart of form/league_add_club.php, from the side
// of the club. The club joins at once; the managers of the league are told (op add_club in
// api/ops/league.php). Offered are the leagues it can join: those that let clubs join by themselves and
// whose conditions it meets (include/league_criteria.php), and any league the user manages.
try
{
	if (!isset($_REQUEST['club_id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('club')));
	}
	$club_id = (int)$_REQUEST['club_id'];
	check_permissions(PERMISSION_CLUB_MANAGER, $club_id);

	list($club_name) = Db::record(get_label('club'), 'SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);

	dialog_title(get_label('Join a league/federation'));

	$options = '';
	$query = new DbQuery(
		'SELECT l.id, nl.name, l.club_criteria, l.langs FROM leagues l' .
			' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' WHERE (l.flags & ' . LEAGUE_FLAG_CLOSED . ') = 0 AND l.id NOT IN (SELECT league_id FROM league_clubs WHERE club_id = ?)' .
			' ORDER BY nl.name', $club_id);
	while ($row = $query->next())
	{
		list($league_id, $league_name, $criteria_json, $league_langs) = $row;
		if (!is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
		{
			$criteria = new LeagueCriteria($criteria_json, $league_langs);
			if (!$criteria->self_join || count($criteria->failures($club_id)) > 0)
			{
				continue;
			}
		}
		$options .= '<option value="' . (int)$league_id . '">' . $league_name . '</option>';
	}
	if ($options == '')
	{
		throw new FatalExc(get_label('There is no league you can add [0] to', $club_name));
	}

	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="120"><label for="form-league">' . get_label('League') . ':</label></td><td><select id="form-league">' . $options . '</select></td></tr>';
	echo '</table>';

?>
	<script>
	function commit(onSuccess)
	{
		json.post("api/ops/league.php",
		{
			op: "add_club"
			, league_id: $("#form-league").val()
			, club_id: <?php echo $club_id; ?>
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
