<?php

require_once 'include/club.php';
require_once 'include/details_tab.php';
require_once 'include/cards.php';

define('CLUB_TAB_DETAILS', 0);
define('CLUB_TAB_RULES', 1);
define('CLUB_TAB_LEAGUES', 2);
define('CLUB_TAB_ADDRESS', 3);

// The page a club is managed on, as steps (see include/details_tab.php): its fields, the ones of the
// dialog that edited it; its rules; the leagues it is in; and, while the club has no address, its
// first address. Opened by the first item of its menu "≡". A club just made in create.php comes here
// on its rules, so that whoever made it sees what its game days will be played by and changes what
// the club does differently, then on to its leagues, and then to the place it plays at.
class Page extends ClubPageBase
{
	private $tab;
	private $has_address;

	protected function show_body()
	{
		check_permissions(PERMISSION_CLUB_MANAGER, $this->id);
		$this->tab = isset($_REQUEST['tab']) ? (int)$_REQUEST['tab'] : CLUB_TAB_DETAILS;
		// The step of the address is there only for a club that has none in use: one that has, adds
		// more on its list of addresses.
		list($count) = Db::record(get_label('address'), 'SELECT COUNT(*) FROM addresses WHERE club_id = ? AND (flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0', $this->id);
		$this->has_address = ($count > 0);
		if ($this->tab != CLUB_TAB_RULES && $this->tab != CLUB_TAB_LEAGUES && ($this->tab != CLUB_TAB_ADDRESS || $this->has_address))
		{
			$this->tab = CLUB_TAB_DETAILS;
		}

		$steps = array(
			array(details_tab_name(), 'goTo({tab:' . CLUB_TAB_DETAILS . '})'),
			array(get_label('Rules'), 'goTo({tab:' . CLUB_TAB_RULES . '})'),
			array(get_label('Leagues'), 'goTo({tab:' . CLUB_TAB_LEAGUES . '})'));
		if (!$this->has_address)
		{
			$steps[] = array(get_label('Address'), 'goTo({tab:' . CLUB_TAB_ADDRESS . '})');
		}
		wizard_begin($steps, $this->tab);
		if ($this->tab == CLUB_TAB_ADDRESS)
		{
			$this->showAddressTab();
		}
		else if ($this->tab == CLUB_TAB_LEAGUES)
		{
			$this->showLeaguesTab();
		}
		else if ($this->tab == CLUB_TAB_RULES)
		{
			// The rules the club was given when it was made - those of its league, or of the site -
			// edited in place by the editor of the dialog that edits them (form/rules_edit.php).
			echo '<p>' . get_label('These are the rules the game days of your club are played by. They came with the club; look through them and change what your club does differently. Tournaments and game days can still choose other rules.') . '</p>';
			show_details_form('form/rules_edit.php?club_id=' . $this->id);
			wizard_end(
				wizard_back_button('goTo({tab:' . CLUB_TAB_DETAILS . '})'),
				wizard_next_button(get_label('Save'), 'saveRules()', 'details-btn'),
				$this->summary());
		}
		else
		{
			show_details_form('form/club_edit.php?id=' . $this->id);
			wizard_end('', wizard_next_button(get_label('Save'), 'save()', 'details-btn'), wizard_summary_live(get_label('Club')));
		}
	}

	// The leagues the club is in, as the tiles of leagues.php, and the button that adds it to one. The
	// club joins at once; the managers of the league are told and can take it out.
	private function showLeaguesTab()
	{
		global $_lang;

		echo '<p>' . get_label('Add your club to the leagues it plays in. The club joins at once; the managers of the league get an email about it and can take it out of the league. The clubs of a league play its series, and their game days and tournaments can be played by its rules.') . '</p>';
		echo '<div class="toolbar"><a class="btn tb-create" href="#" onclick="mr.addClubLeague(' . $this->id . '); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Add [0]', get_label('league')) . '</span></a></div>';

		$league_pic = new Picture(LEAGUE_PICTURE);
		$count = 0;
		$query = new DbQuery(
			'SELECT l.id, nl.name, l.flags, l.icon, l.web_site FROM league_clubs lc' .
				' JOIN leagues l ON l.id = lc.league_id' .
				' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
				' WHERE lc.club_id = ?' .
				' ORDER BY nl.name',
			$this->id);
		while ($row = $query->next())
		{
			list ($league_id, $league_name, $league_flags, $league_icon, $league_url) = $row;
			if ($count++ == 0)
			{
				echo '<div class="tiles wide">';
			}
			$league_pic->set($league_id, $league_name, $league_flags, $league_icon);
			$menu = card_menu('<button class="icon" onclick="mr.removeLeagueClub(' . $league_id . ', ' . $this->id . ')" title="' . get_label('Remove [0] from [1]', $this->name, $league_name) . '"><img src="images/delete.png" border="0"></button>');
			echo '<div class="tile' . (($league_flags & LEAGUE_FLAG_CLOSED) ? ' is-off' : '') . '">' . $menu . card_logo($league_pic, $league_name);
			echo '<div class="who-txt"><a class="who-name" href="league_main.php?bck=1&id=' . $league_id . '">' . $league_name . '</a>';
			if (!empty($league_url))
			{
				echo '<span class="who-sub">' . PageBase::icon('link') . PageBase::url_host($league_url) . '</span>';
			}
			echo '</div></div>';
		}
		if ($count > 0)
		{
			echo '</div>';
		}
		else
		{
			echo '<p class="empty">' . get_label('No leagues yet.') . '</p>';
		}

		wizard_end(
			wizard_back_button('goTo({tab:' . CLUB_TAB_RULES . '})'),
			$this->has_address ?
				wizard_next_button(get_label('Done'), 'toClub()', 'details-btn') :
				wizard_next_button(get_label('Next'), 'goTo({tab:' . CLUB_TAB_ADDRESS . '})', 'details-btn'),
			$this->summary());
	}

	// What an address is for, and the fields of the first one - the form of the dialog that creates it
	// (form/address_create.php). It can be left for later.
	private function showAddressTab()
	{
		echo '<p>' . get_label('An address is a place where your club plays - a hall, a cafe, a room. Every game day and tournament is played at one of the addresses of its club: players see on its page where to come and find it on the map, and the games and the statistics of every place are kept apart. Add the place where the club plays most of all; the others can be added later.') . '</p>';
		show_details_form('form/address_create.php?club=' . $this->id);
		wizard_end(
			wizard_back_button('goTo({tab:' . CLUB_TAB_LEAGUES . '})'),
			'<span class="wz-btns"><button type="button" class="wz-back" onclick="toClub()"><span>' . get_label('Later') . '</span></button>' .
				wizard_next_button(get_label('Create address'), 'createAddress()', 'details-btn') . '</span>',
			// With the logo chosen for it - see logoChosen() in form/address_create.php; until one
			// is chosen, the initials of the name as it is written.
			wizard_summary_live(get_label('Address'), card_new_picture('wz-sum-logo')));
	}

	// Beside the rules and the leagues: which club they are of.
	private function summary()
	{
		$pic = new Picture(CLUB_PICTURE);
		$pic->set($this->id, $this->name, $this->flags, $this->icon);
		$logo = PageBase::capture(function() use ($pic) { $pic->show(TNAILS_DIR, false); });
		return wizard_summary(get_label('Club'), array(details_tab_name() => array(
			array(get_label('Name'), $this->name),
			array(get_label('City'), $this->city . ', ' . $this->country))), $logo);
	}

	protected function js()
	{
?>
		function save()
		{
			detailsCommit(function() { refr(); });
		}

		// Saved, the rules lead on to the leagues.
		function saveRules()
		{
			detailsCommit(function() { goTo({tab: <?php echo CLUB_TAB_LEAGUES; ?>}); });
		}

		function toClub()
		{
			goTo('club_main.php?id=<?php echo $this->id; ?>');
		}

		// The address is the last step: made, the club goes on to its page.
		function createAddress()
		{
			detailsCommit(toClub);
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Management'));

?>
