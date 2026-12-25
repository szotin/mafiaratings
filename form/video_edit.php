<?php

require_once '../include/session.php';
require_once '../include/languages.php';
require_once '../include/club.php';
require_once '../include/datetime.php';

initiate_session();

try
{
	dialog_title(get_label('Edit [0]', get_label('video')));
	
	if ($_profile == NULL)
	{
		throw new FatalExc(get_label('No permissions'));
	}

	if (!isset($_REQUEST['id']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('video')));
	}
	$video_id = (int)$_REQUEST['id'];
	
	list ($club_id, $event_id, $tournament_id, $user_id, $game_id, $type, $lang, $time) = Db::record(get_label('video'), 'SELECT v.club_id, v.event_id, v.tournament_id, v.user_id, g.id, v.type, v.lang, v.video_time FROM videos v LEFT OUTER JOIN games g ON g.video_id = v.id WHERE v.id = ?', $video_id);
	$type = (int)$type;
	check_permissions(PERMISSION_CLUB_MEMBER | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
	
	if (!$_profile->is_club_manager($club_id) && $_profile->user_id != $user_id)
	{
		throw new FatalExc(get_label('No permissions'));
	}
	if (isset($_profile->clubs[$club_id]))
	{
		$club = $_profile->clubs[$club_id];
	}
	else
	{
		$club = new stdClass();
		list($club->name, $club->langs, $club->club_flags, $club->club_icon, $club->timezone) = Db::record(get_label('club'), 'SELECT nc.name, c.langs, c.flags, c.icon, ct.timezone FROM clubs c JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 JOIN cities ct ON ct.id = c.city_id WHERE c.id = ?', $club_id);
	}
	
	if ($game_id != NULL)
	{
		throw new Exc(get_label('This video [1] is attached to the game #[0]. It can not be edited.', $game_id, $video_id));
	}
	
	$langs = $club->langs;
	$datetime = timestamp_to_string($time, $club->timezone, true);
	
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td colspan="2"><table class="transp" width="100%"><tr><td width="40">';
	$club_pic = new Picture(CLUB_PICTURE);
	$club_pic->set($club_id, $club->name, $club->club_flags, $club->club_icon);
	$club_pic->show(ICONS_DIR, false, 40);
	echo '</td><td align="center"><b>' . $club->name;
	echo '</b></td></tr></table></td></tr>';
	echo '<tr><td width="140"><label for="form-type">'.get_label('Video type').':</label></td><td><select id="form-type">';
	show_option(VIDEO_TYPE_LEARNING, $type, get_label('Learning video'));
	show_option(VIDEO_TYPE_GAME, $type, get_label('Game'));
	echo '</select></td></tr>';
	if ($event_id != NULL)
	{
		echo '<input type="hidden" id="form-datetime" value="' . $datetime . '">';
	}
	else
	{
		echo '<tr><td><label for="form-datetime">' . get_label('Date') . ':</label></td><td><input type="datetime-local" id="form-datetime" value="' . $datetime . '"></td></tr>';
	}
	
	if (is_valid_lang($langs))
	{
		echo '<input type="hidden" id="form-lang" value="' . $lang . '">';
	}
	else
	{
		echo '<tr><td><label for="form-lang">'.get_label('Language').':</label></td><td>';
		show_lang_select('form-lang', $lang, $langs);
		echo '</td></tr>';
	}
	echo '</table>';

?>
	<script>
	function commit(onSuccess)
	{
		json.post("api/ops/video.php",
		{
			op: "change"
			, video_id: <?php echo $video_id; ?>
			, vtype: $("#form-type").val()
			, lang: $("#form-lang").val()
			, time: $("#form-datetime").val()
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