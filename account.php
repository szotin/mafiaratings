<?php

require_once 'include/account_page.php';
require_once 'include/city.php';
require_once 'include/country.php';
require_once 'include/image.php';
require_once 'include/languages.php';

// The tab Profile of the settings of the account (include/account_page.php): what the other players see about the
// user - the name, the picture, where they are from, their main club, the languages they play in - and the ids on
// the other sites. Saved all at once, by the button under it; the main club at once, as it is chosen.
class Page extends AccountPageBase
{
	private $name_id;
	private $city_name;
	private $country_name;
	private $langs;
	private $phone;
	private $mwt_id;

	protected function prepare()
	{
		global $_lang;

		parent::prepare();
		list($this->name_id, $this->langs, $this->phone, $this->mwt_id, $this->city_name, $this->country_name) = Db::record(get_label('user'),
			'SELECT u.name_id, u.languages, u.phone, u.mwt_id, nct.name, ncr.name FROM users u' .
			' JOIN cities ct ON ct.id = u.city_id' .
			' JOIN countries cr ON cr.id = ct.country_id' .
			' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & ' . $_lang . ') <> 0' .
			' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & ' . $_lang . ') <> 0' .
			' WHERE u.id = ?', $this->user_id);
	}

	protected function show_body()
	{
		global $_profile;

		echo '<div class="acc-profile">';
		echo '<div class="acc-pic">';
		start_change_icon_button(USER_PIC_CODE, $this->user_id);
		$pic = new Picture(USER_PICTURE);
		$pic->set($this->user_id, $_profile->user_name, $_profile->user_flags, $_profile->user_icon);
		echo card_picture($pic, $_profile->user_name, ICONS_DIR, true);
		echo '<span>' . get_label('Change picture') . '</span>';
		end_change_icon_button();
		echo '</div>';

		echo '<div class="acc-main">';
		AccountPageBase::start_section();
		$name_id = $this->name_id;
		AccountPageBase::row(get_label('User name'), PageBase::capture(function() use ($name_id)
		{
			Names::show_control(new Names($name_id, get_label('user name')));
		}), 'form-name');
		$country_name = $this->country_name;
		AccountPageBase::row(get_label('Country'), PageBase::capture(function() use ($country_name)
		{
			show_country_input('form-country', $country_name, 'form-city');
		}), 'form-country');
		$city_name = $this->city_name;
		AccountPageBase::row(get_label('City'), PageBase::capture(function() use ($city_name)
		{
			show_city_input('form-city', $city_name, 'form-country');
		}), 'form-city');
		$langs = $this->langs;
		AccountPageBase::row(get_label('Languages'), PageBase::capture(function() use ($langs)
		{
			langs_checkboxes($langs);
		}));
		AccountPageBase::row(get_label('Phone'), '<input id="form-phone" value="' . htmlspecialchars((string)$this->phone, ENT_QUOTES, 'UTF-8') . '">', 'form-phone');
		AccountPageBase::row(get_label('MWT account id'), '<input id="form-mwt" value="' . htmlspecialchars((string)$this->mwt_id, ENT_QUOTES, 'UTF-8') . '">', 'form-mwt');
		AccountPageBase::end_section('<button onclick="saveProfile()">' . get_label('Save') . '</button>');

		// The main club is saved as it is chosen, as in the dialog of the account (form/user_main_club.php draws the
		// select); the clubs themselves are joined and left on the tab Clubs of the player's page.
		AccountPageBase::start_section(get_label('Clubs'));
		AccountPageBase::row(get_label('Main club'), '<div id="form-main-club-div"></div>', 'form-main-club');
		AccountPageBase::row('', '<a href="user_clubs.php?id=' . $this->user_id . '">' . get_label('Join a club or leave one on the tab Clubs of your page.') . '</a>');
		AccountPageBase::end_section();
		echo '</div></div>';
	}

	protected function js()
	{
		parent::js();
?>
		function refreshMainClub()
		{
			http.get("form/user_main_club.php?user_id=<?php echo $this->user_id; ?>", function(html) { $("#form-main-club-div").html(html); });
		}
		refreshMainClub();

		// Called by the select of form/user_main_club.php.
		function setMainClub()
		{
			json.post("api/ops/user.php", { op: 'edit', club_id: $("#form-main-club").val() }, refreshMainClub, refreshMainClub);
		}

		function saveProfile()
		{
			var request =
			{
				op: 'edit'
				, country: $("#form-country").val()
				, city: $("#form-city").val()
				, phone: $("#form-phone").val()
				, mwt_id: $("#form-mwt").val()
				, langs: mr.getLangs()
			};
			nameControl.fillRequest(request);
			json.post("api/ops/user.php", request, refr);
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Settings'));

?>
