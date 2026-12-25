<?php

require_once '../include/session.php';
require_once '../include/cards.php';
require_once '../include/languages.php';
require_once '../include/url.php';
require_once '../include/email.php';
require_once '../include/security.php';
require_once '../include/names.php';

initiate_session();

try
{
	dialog_title(get_label('Create [0]', get_label('league')));
	
	$langs = $_profile->user_langs;
	$email = $_profile->user_email;

	echo '<table class="dialog_form" width="100%">';
	// Anyone creates a league at once; only an administrator can make it global.
	$is_admin = is_permitted(PERMISSION_ADMIN);
	echo '<tr><td width="140" valign="top"><label for="form-name">'.get_label('League name').':</label></td><td>';
	Names::show_control(new Names(0, get_label('league name')));
	echo '</td></tr>';

	// The logo, as in form/tournament_create.php: only chosen here - and shown - and uploaded by
	// commit() once the league is made.
	echo '<tr><td><label for="form-logo">' . get_label('Logo') . ':</label></td><td>';
	echo '<input type="file" id="form-logo" accept="image/*" style="display:none" onchange="logoChosen()">';
	echo '<button type="button" class="upload" onclick="$(\'#form-logo\').trigger(\'click\');">';
	echo card_new_picture('form-logo') . '</button>';
	echo '</td></tr>';
	echo '<tr><td><label for="form-url">'.get_label('Web site').':</label></td><td><input class="longest" id="form-url"> </td></tr>';
				
	echo '<tr><td>'.get_label('Languages').':</td><td>';
	langs_checkboxes($langs);
	echo '</td></tr>';
				
	echo '<tr><td><label for="form-email">'.get_label('Contact email').':</label></td><td>';
	echo '<input class="longest" id="form-email" value="' . htmlspecialchars($email, ENT_QUOTES) . '">';
	echo '</td></tr>';
				
	echo '<tr><td><label for="form-phone">'.get_label('Contact phone(s)').':</label></td><td>';
	echo '<input class="longest" id="form-phone">';
	echo '</td></tr>';
	
	if ($is_admin)
	{
		echo '<tr><td colspan="2">';
		echo '<label><input type="checkbox" id="form-elite"> ' . get_label('global league. The default rules and scoring systems of a global league are offered to every club, and it can create elite series that bring more rating points.') . '</label>';
		echo '</td></tr>';
	}
	
	echo '</table>';
				
?>	
	<script>
	function commit(onSuccess)
	{
		let languages = mr.getLangs();
		
		let flags = 0;
		if ($("#form-elite").attr('checked')) flags |= <?php echo LEAGUE_FLAG_GLOBAL; ?>;
		
		let request =
		{
			op: 'create'
			, url: $("#form-url").val()
			, email: $("#form-email").val()
			, phone: $("#form-phone").val()
			, langs: languages
			, flags: flags
		};
		nameControl.fillRequest(request);
		json.post("api/ops/league.php", request, function(obj)
		{
			// The league is made whatever happens to its logo: a logo that fails to upload is said,
			// and can be changed on the first tab of its management.
			var logo = document.getElementById('form-logo').files[0];
			if (!logo)
			{
				onSuccess(obj);
				return;
			}
			json.upload('api/ops/icon.php',
			{
				op: "upload"
				, type: "<?php echo LEAGUE_PIC_CODE; ?>"
				, id: obj.league_id
				, picture: logo
			},
			<?php echo UPLOAD_LOGO_MAX_SIZE; ?>,
			function() { onSuccess(obj); },
			function(message) { dlg.error(message, null, null, function() { onSuccess(obj); }); return true; });
		});
	}

	function logoChosen()
	{
		var file = document.getElementById('form-logo').files[0];
		if (file && window.URL)
		{
			// The picture chosen takes the place of the initials, in the row of the form and
			// in the summary beside it - see wizardLogo() in include/details_tab.php.
			wizardLogo(URL.createObjectURL(file));
		}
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