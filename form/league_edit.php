<?php

require_once '../include/session.php';
require_once '../include/league.php';
require_once '../include/image.php';
require_once '../include/url.php';
require_once '../include/names.php';

initiate_session();

try
{
	dialog_title(get_label('Edit [0]', get_label('league')));

	if (!isset($_REQUEST['id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('league')));
	}
	$id = $_REQUEST['id'];
	
	if ($_profile == NULL || !$_profile->is_league_manager($id))
	{
		throw new FatalExc(get_label('No permissions'));
	}
	
	list ($name_id, $name, $url, $email, $phone, $langs, $flags, $icon) =
		Db::record(get_label('league'),
			'SELECT l.name_id, n.name, l.web_site, l.email, l.phone, l.langs, l.flags, l.icon'.
			' FROM leagues l'.
			' JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0'.
			' WHERE l.id = ?', $id);

	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="140" valign="top"><label for="form-name">' . get_label('League name') . ':</label></td><td>';
	Names::show_control(new Names($name_id, get_label('league name')));
	echo '</td></tr>';

	// The logo is a row like the rest: the picture is the button that changes it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	start_change_icon_button(LEAGUE_PIC_CODE, $id);
	$league_pic = new Picture(LEAGUE_PICTURE);
	$league_pic->set($id, $name, $flags, $icon);
	echo card_picture($league_pic, $name, ICONS_DIR, true);
	end_change_icon_button();
	echo '</td></tr>';

	echo '<tr><td><label for="form-url">'.get_label('Web site').':</label></td><td><input id="form-url" class="longest" value="' . htmlspecialchars($url, ENT_QUOTES) . '"></td></tr>';
	
	echo '<tr><td valign="top">'.get_label('Languages').':</td><td>';
	langs_checkboxes($langs);
	echo '</td></tr>';
	
	echo '<tr><td><label for="form-email">'.get_label('Contact email').':</label></td><td><input class="longest" id="form-email" value="' . htmlspecialchars($email, ENT_QUOTES) . '"></td></tr>';
	echo '<tr><td><label for="form-phone">'.get_label('Contact phone(s)').':</label></td><td><input class="longest" id="form-phone" value="' . htmlspecialchars($phone, ENT_QUOTES) . '"></td></tr>';
	
	// The scoring system, the normalizer and the gaining system of the league are its defaults,
	// set in Rules of its management menu.
	
	if (is_permitted(PERMISSION_ADMIN))
	{
		echo '<tr><td colspan="2">';
		echo '<label><input type="checkbox" id="form-elite"';
		if ($flags & LEAGUE_FLAG_GLOBAL)
		{
			echo ' checked';
		}
		echo  '> ' . get_label('global league. The default rules and scoring systems of a global league are offered to every club, and it can create elite series that bring more rating points.') . '</label>';
		echo '</td></tr>';
	}
	
	echo '</table>';
	
?>	
	<script>
	function commit(onSuccess)
	{
		let flags = 0;
		if ($("#form-elite").attr('checked')) flags |= <?php echo LEAGUE_FLAG_GLOBAL; ?>;
		let languages = mr.getLangs();
		let request =
		{
			op: "change"
			, league_id: <?php echo $id; ?>
			, url: $("#form-url").val()
			, email: $("#form-email").val()
			, phone: $("#form-phone").val()
			, langs: languages
			, flags: flags
		};
		nameControl.fillRequest(request);
		json.post("api/ops/league.php", request, onSuccess);
	}
	</script>
<?php	
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e, true);
	echo '<error=' . $e->getMessage() . '>';
}

?>
