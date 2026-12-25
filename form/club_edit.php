<?php

require_once '../include/session.php';
require_once '../include/currency.php';
require_once '../include/club.php';
require_once '../include/address.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/image.php';
require_once '../include/url.php';
require_once '../include/names.php';

initiate_session();

try
{
	dialog_title(get_label('Edit [0]', get_label('club')));

	if (!isset($_REQUEST['id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('club')));
	}
	$id = $_REQUEST['id'];
	
	if ($_profile == NULL || !$_profile->is_club_manager($id))
	{
		throw new FatalExc(get_label('No permissions'));
	}
	
	$club = $_profile->clubs[$id];

	list ($name_id, $url, $email, $phone, $fee, $currency_id, $flags, $icon, $system_league_id) =
		Db::record(get_label('club'), 'SELECT name_id, web_site, email, phone, fee, currency_id, flags, icon, system_league_id FROM clubs WHERE id = ?', $id);
	if (is_null($currency_id))
	{
		list($currency_id) = Db::record(get_label('country'), 'SELECT co.currency_id FROM clubs c JOIN cities ci ON ci.id = c.city_id JOIN countries co ON co.id = ci.country_id WHERE c.id = ?', $id);
	}
	$currency_id = (int)$currency_id;
		
	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="140" valign="top"><label for="form-name">' . get_label('Club name') . ':</label></td><td>';
	Names::show_control(new Names($name_id, get_label('club name')));
	echo '</td></tr>';

	// The logo is a row like the rest: the picture is the button that changes it.
	echo '<tr><td>' . get_label('Logo') . ':</td><td>';
	start_change_icon_button(CLUB_PIC_CODE, $id);
	$club_pic = new Picture(CLUB_PICTURE);
	$club_pic->set($id, $club->name, $flags, $icon);
	echo card_picture($club_pic, $club->name, ICONS_DIR, true);
	end_change_icon_button();
	echo '</td></tr>';
	
	echo '<tr><td><label for="form-country">' . get_label('Country') . ':</label></td><td>';
	show_country_input('form-country', $club->country, 'form-city');
	echo '</td></tr>';

	echo '<tr><td><label for="form-city">' . get_label('City') . ':</label></td><td>';
	show_city_input('form-city', $club->city, 'form-country');
	echo '</td></tr>';

	// The system of the club. Changing it makes the defaults of the new one - of a league, or of the
	// site (the parent club for a sub-club) for none - the defaults of the club; what the club had
	// stays with it as its other rules and systems. Otherwise the defaults are set in Rules of the
	// management menu of the club.
	echo '<tr><td><label for="form-system">' . get_label('System') . ':</label></td><td>';
	show_system_league_select('form-system', $system_league_id);
	echo '</td></tr>';

	echo '<tr><td><label for="form-parent">' . get_label('Parent club') . ':</label></td><td>';
	echo '<select id="form-parent">';
	show_option(0, $club->parent_id, '');
	$query = new DbQuery(
		'SELECT c.id, nc.name'.
		' FROM clubs c'.
		' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
		' WHERE c.parent_id IS NULL AND (c.flags & ' . CLUB_FLAG_CLOSED . ') = 0 AND c.id <> ?'.
		' ORDER BY nc.name', $club->id);
	while ($row = $query->next())
	{
		list($c_id, $c_name) = $row;
		show_option((int)$c_id, $club->parent_id, $c_name);
	}
	echo '</select>';
	echo '</td></tr>';

	echo '<tr><td valign="top">'.get_label('Languages').':</td><td>';
	langs_checkboxes($club->langs);
	echo '</td></tr>';

	echo '<tr><td><label for="form-url">'.get_label('Web site').':</label></td><td><input id="form-url" class="longest" value="' . htmlspecialchars($url, ENT_QUOTES) . '"></td></tr>';
	echo '<tr><td><label for="form-email">'.get_label('Contact email').':</label></td><td><input class="longest" id="form-email" value="' . htmlspecialchars($email, ENT_QUOTES) . '"></td></tr>';
	echo '<tr><td><label for="form-phone">'.get_label('Contact phone(s)').':</label></td><td><input class="longest" id="form-phone" value="' . htmlspecialchars($phone, ENT_QUOTES) . '"></td></tr>';

	show_fee_row(get_label('Admission rate'), $fee, $currency_id);

	// The address the forms of a new event and of a new tournament offer first. The addresses that are not
	// used are not offered - see club_default_address_id().
	$default_addr_id = club_default_address_id($id);
	echo '<tr><td><label for="form-address">' . get_label('Default address') . ':</label></td><td><select id="form-address">';
	show_option(0, $default_addr_id, '');
	$query = new DbQuery(
		'SELECT a.id, n.name FROM addresses a JOIN names n ON n.id = a.name_id AND (n.langs & ' . $_lang . ') <> 0' .
		' WHERE a.club_id = ? AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0 ORDER BY n.name', $id);
	while ($row = $query->next())
	{
		list($a_id, $a_name) = $row;
		show_option((int)$a_id, $default_addr_id, $a_name);
	}
	echo '</select></td></tr>';

	echo '</table>';
	
?>	
	<script>
	function feeChanged()
	{
		$("#form-fee-unknown").prop('checked', 0);
	}
	
	function feeUnknownClicked()
	{
		if ($("#form-fee-unknown").attr('checked'))
		{
			$("#form-fee").val('');
		}
	}
	
	function commit(onSuccess)
	{
		var languages = mr.getLangs();
		var request =
		{
			op: "change"
			, club_id: <?php echo $id; ?>
			, parent_id: $("#form-parent").val()
			, url: $("#form-url").val()
			, email: $("#form-email").val()
			, phone: $("#form-phone").val()
			, fee: ($("#form-fee-unknown").attr('checked') ? -1 : $("#form-fee").val())
			, currency_id: $("#form-currency").val()
			, city: $("#form-city").val()
			, country: $("#form-country").val()
			, langs: languages
			, system_league_id: $("#form-system").val()
			, address_id: $("#form-address").val()
		};
		nameControl.fillRequest(request);
		json.post("api/ops/club.php", request, onSuccess);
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
