<?php

require_once '../include/session.php';
require_once '../include/cards.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/club.php';

initiate_session();

try
{
	dialog_title(get_label('Create [0]', get_label('address')));

	if (!isset($_REQUEST['club']))
	{
		throw new Exc(get_label('Unknown [0]', get_label('club')));
	}
	$club_id = $_REQUEST['club'];
	
	check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_CLUB_MANAGER, $club_id);
	list($city_name, $country_name) = Db::record(get_label('club'),
		'SELECT ni.name, no.name FROM clubs c' .
			' JOIN cities i ON c.city_id = i.id' .
			' JOIN countries o ON i.country_id = o.id' .
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
			' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
			' WHERE c.id = ?', 
		$club_id);

	echo '<table class="dialog_form" width="100%">';
	
	echo '<tr><td width="120" valign="top"><label for="form-name">'.get_label('Address name').':</label></td><td>';
	Names::show_control(new Names(0, get_label('Address name'), NULL, 0, NULL, 'name', false));
	echo '</td></tr>';

	// The logo, as in form/tournament_create.php: there is no address to give it to yet, so it is only
	// chosen here - and shown - and is uploaded by commit() once the address is made. Without one the
	// address shows the piece of the map the site makes for it. The picture is the button that chooses it.
	echo '<tr><td><label for="form-logo">' . get_label('Logo') . ':</label></td><td>';
	echo '<input type="file" id="form-logo" accept="image/*" style="display:none" onchange="logoChosen()">';
	echo '<button type="button" class="upload" onclick="$(\'#form-logo\').trigger(\'click\');">';
	echo card_new_picture('form-logo') . '</button>';
	echo '</td></tr>';
	
	echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
	show_country_input('form-country', $country_name, 'form-city');
	echo '</td></tr>';

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', $city_name, 'form-country');
	echo '</td></tr>';

	echo '<tr><td><label for="form-address">'.get_label('Address').':</label></td><td><input id="form-address"></td></tr>';
	echo '</table>';
?>	
	<script>
	function commit(onSuccess)
	{
		var params =
		{
			op: "create"
			, club_id: <?php echo $club_id; ?>
			, address: $("#form-address").val()
			, city: $("#form-city").val()
			, country: $("#form-country").val()
		};
		nameControl.fillRequest(params);
		json.post("api/ops/address.php", params, function(obj)
		{
			// The address is made whatever happens to its logo: a logo that fails to upload is said,
			// and can be changed on the page the address is managed on.
			var logo = document.getElementById('form-logo').files[0];
			if (!logo)
			{
				onSuccess(obj);
				return;
			}
			json.upload('api/ops/icon.php',
			{
				op: "upload"
				, type: "<?php echo ADDRESS_PIC_CODE; ?>"
				, id: obj.address_id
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