<?php

require_once '../include/session.php';
require_once '../include/club.php';
require_once '../include/address.php';
require_once '../include/country.php';
require_once '../include/city.php';
require_once '../include/image.php';

initiate_session();

try
{
	dialog_title(get_label('Edit [0]', get_label('address')));

	if (!isset($_REQUEST['id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('address')));
	}
	$id = $_REQUEST['id'];
	
	list ($name_id, $name, $address, $map_url, $flags, $icon, $city, $country, $club_id) = 
		Db::record(
			get_label('address'), 
			'SELECT a.name_id, na.name, a.address, a.map_url, a.flags, a.icon, ni.name, no.name, a.club_id FROM addresses a' .
				' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' JOIN cities i ON i.id = a.city_id' .
				' JOIN countries o ON o.id = i.country_id' .
				' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
				' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
				' WHERE a.id = ?',
			$id);
	check_permissions(PERMISSION_CLUB_REFEREE | PERMISSION_CLUB_MANAGER, $club_id);
			
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="120" valign="top"><label for="form-name">' . get_label('Address name') . ':</label></td><td>';
	Names::show_control(new Names($name_id, get_label('Address name')));
	echo '</td></tr>';

	// The logo is a row like the rest: the picture is the button that changes it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	start_change_icon_button(ADDRESS_PIC_CODE, $id);
	$address_pic = new Picture(ADDRESS_PICTURE);
	$address_pic->set($id, $name, $flags, $icon);
	echo card_picture($address_pic, $name, ICONS_DIR, true);
	end_change_icon_button();
	echo '</td></tr>';
	
	echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
	show_country_input('form-country', $country, 'form-city');
	echo '</td></tr>';

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', $city, 'form-country');
	echo '</td></tr>';

	echo '<tr><td><label for="form-address">'.get_label('Address').':</label></td><td><input class="longest" id="form-address" value="' . htmlspecialchars($address, ENT_QUOTES) . '"></td></tr>';
	
	echo '</table>';
	
?>	
	<script>
	function commit(onSuccess)
	{
		var params = 
		{
			op: "change"
			, address_id: <?php echo $id; ?>
			, address: $("#form-address").val()
			, city: $("#form-city").val()
			, country: $("#form-country").val()
		};
		nameControl.fillRequest(params);
		json.post("api/ops/address.php", params, onSuccess);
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
