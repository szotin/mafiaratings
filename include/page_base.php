<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/picture.php';
// card_art() builds the picture of an entity on its band - see show_entity_header().
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/oauth.php';
require_once __DIR__ . '/notification.php';

define('PROMPT_TYPE_NONE', 0);
define('PROMPT_TYPE_INFO', 1);
define('PROMPT_TYPE_ERROR', 2);
define('PROMPT_TYPE_WARNING', 3);

define('INDEXING_POLICY_NONE', 0);
define('INDEXING_POLICY_INDEX', 1);
define('INDEXING_POLICY_INDEX_FOLLOW', 2);


class PageBase
{
	private $_state;
	
	protected $_title;
	protected $_locked;
	protected $_admin;
	protected $_indexing_policy;
	
	private $_prompt;
	private $_prompt_type;
	private $_login;
	private $_login_prompt; // the prompt is the message of the login dialog (see error())

	protected $user_pic;
	protected $club_pic;

	// For players only: a guest is offered the login instead of the page, and asked before prepare() reads
	// anything, so that it costs no query. The pages of the stats are like this: on 2026-12-09 the comparison
	// of players took six million requests in a day from a botnet - two million addresses, forged browsers
	// and referers, the parameters copied off our own links - and the host answered by turning the whole site
	// away; whoever actually plays here has an account to sign in with. Their menu items stay for a guest, to
	// show what there is to see after signing in.
	protected $login_required = false;

	function __construct()
	{
		initiate_session();
		// Before anything is written: the tab's id goes back in a cookie.
		get_back_tab_id();
		$this->user_pic = new Picture(USER_PICTURE);
		$this->club_pic = new Picture(CLUB_PICTURE);
		$this->_indexing_policy = INDEXING_POLICY_NONE;
	}
	
	final function run($title = '')
	{
		global $_profile;
		
		if (REQUEST_PROFILING > 0)
		{
			$this->start = microtime(true);
		}
		
		$this->_prompt = NULL;
		$this->_prompt_type = PROMPT_TYPE_NONE;
		$this->_login = 0;
		$this->_login_prompt = false;
		if (isset($_REQUEST['_login_']))
		{
			$this->_login = $_REQUEST['_login_'];
			if (is_numeric($this->_login))
			{
				$this->_login = (int)$this->_login;
			}
		}
		$this->_title = $title;
		$this->_state = PAGE_STATE_EMPTY;
		$this->_locked = is_site_locked();
		$this->_admin = ($_profile != NULL && $_profile->is_admin());
		
		$title_shown = false;
		$header_shown = false;
		$footer_shown = false;
		$redirected = false;

		try
		{
			if ($this->login_required)
			{
				check_permissions(PERMISSION_USER);
			}
			$this->prepare();
			// A page that can hand out what it shows as a file - the standings as a CSV - sends the
			// file here instead of itself, when that is what is asked for. Not while the site is
			// locked: then there is nothing but the lock page to be had.
			if ((!$this->_locked || $this->_admin) && $this->send_file())
			{
				return;
			}
			$this->show_header();
			$header_shown = true;
			// We are not showing lock page for administrators. They should be able to work even in the locked state.
			// They have fully functional site with the icon in the corner signalling that the site is locked.
			if ($this->_locked && !$this->_admin)
			{
				$title_shown = true;
				$this->open_content();
				$this->show_lock_page();
			}
			else
			{
				$this->show_title_band();
				$title_shown = true;
				$this->show_body();
			}
			
			$this->show_footer();
			$footer_shown = true;
		}
		catch (RedirectExc $e)
		{
			$url = $e->get_url();
			header('location: ' . $url);
			$redirected = true;
			try
			{
				if (!$header_shown)
				{
					$this->show_header();
				}
				echo '<a href="' . $url . '">' . get_label('Click here if you were not redirected.') . '</a>';
				if (!$footer_shown)
				{
					$this->show_footer();
				}
			}
			catch (Exception $e)
			{
				Exc::log($e);
			}
		}
		catch (Exception $e)
		{
			Db::rollback();
			Exc::log($e);
			$this->error($e);
			try
			{
				if (!$header_shown)
				{
					$this->show_header();
				}
				if (!$title_shown)
				{
					// The plain heading rather than the page's own. A page writes its heading
					// out of what prepare() read - the name of the event, the club it belongs
					// to, the buttons its manager is given - and prepare() is what just threw,
					// so none of that is there. Asked for the heading anyway, the page wrote
					// one out of nothing: a warning in the log for every field of it, some
					// thirty of them per failed request, which is the greater part of what the
					// error log on the production server had grown to. And where such a page
					// counted one of those fields instead of printing it, PHP 8 stopped it a
					// second time - see the count() of the series in TournamentPageBase. The
					// base heading is the title the page was run under and a back button, and
					// both of those are known whatever prepare() did.
					$this->show_title_band(true);
				}
				else
				{
					$this->open_content();
				}
				if (!$footer_shown)
				{
					$this->show_footer();
				}
			}
			catch (Exception $e)
			{
				Exc::log($e);
			}
		}
		
		// Javascript. Not on a page that redirects: the browser goes on without running it, and what the
		// script does once - such as the dialog after logging in with Google - would be used up on it.
		if (!$redirected)
		{
			try
			{
				$this->_js();
			}
			catch (Exception $e)
			{
				Exc::log($e);
			}
		}
		
		if (REQUEST_PROFILING > 0)
		{
			write_profiling_info(microtime(true) - $this->start);
		}
	}
	
	// The heading of the page goes on the dark band across the top - the page's title, or the
	// picture, name and tabs of the club, event, tournament... it belongs to - and everything
	// after it on the sheet of the page below. A page whose heading prints nothing (the game)
	// gets no band. $base_title: the plain heading of PageBase rather than the page's own; see
	// the catch in run().
	private function show_title_band($base_title = false)
	{
		ob_start();
		try
		{
			if ($base_title)
			{
				PageBase::show_title();
			}
			else
			{
				$this->show_title();
			}
		}
		catch (Exception $e)
		{
			ob_end_clean();
			throw $e;
		}
		$title = ob_get_clean();
		if (trim($title) != '')
		{
			// The menu of a club, an event, a tournament... is the first row of its heading, but in the
			// look of the site its tabs run along the bottom edge of the band: moved to the end.
			if (preg_match('#<nav class="tabs">.*?</nav>#s', $title, $matches))
			{
				$title = str_replace($matches[0], '', $title) . $matches[0];
			}
			echo '<section class="mast"><div class="wrap">' . $title . '</div></section>';
		}
		$this->open_content();
	}

	private $_content_open = false;

	private function open_content()
	{
		if (!$this->_content_open)
		{
			echo '<div class="wrap page ' . $this->content_class() . '">';
			$this->_content_open = true;
		}
	}

	// The class of <body>, for a page that is not drawn the way the others are: the game takes the
	// whole window, without the header and the footer of the site (game-full in game_look.css).
	protected function body_class()
	{
		return '';
	}

	// The class of the sheet the page's content is on. 'site-look' restyles the markup every page shares -
	// the bordered tables, buttons, inputs - in the look of the site. A page with a look of its own,
	// as the game is, returns something else.
	protected function content_class()
	{
		return 'site-look';
	}

	private function show_lock_page()
	{
		global $_profile;
		
		echo '<h3>' . get_label('[0] is under maintenance. Please come again later.', PRODUCT_NAME) . '</h3>';
		echo '<div class="lock-ic">' . PageBase::icon('tool') . '</div>';
		if ($_profile != NULL && $_profile->is_admin())
		{
			echo '<p><input type="submit" class="btn norm" value="Unlock the site" onclick="mr.lockSite(false)"></p>';
		}
	}
	
	final function show_header()
	{
		global $_session_state, $_profile, $_lang;
		
		if ($this->_state != PAGE_STATE_EMPTY)
		{
			return;
		}
		
		echo '<!DOCTYPE HTML>';
		echo '<html>';
		echo '<head>';
		echo '<title>' . PRODUCT_NAME . ': ' . $this->_title . '</title>';
		echo '<META content="text/html; charset=utf-8" http-equiv=Content-Type>';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
		echo '<link rel="icon" type="image/svg+xml" href="images/favicon.svg">';
		switch ($this->_indexing_policy)
		{
		case INDEXING_POLICY_NONE:
			echo '<meta name="robots" content="noindex, nofollow">';
			break;
		case INDEXING_POLICY_INDEX:
			echo '<meta name="robots" content="nofollow">';
			break;
		case INDEXING_POLICY_INDEX_FOLLOW:
		default:
			break;
		}
		echo '<script src="js/jquery.min.js"></script>';
		echo '<script src="js/jquery-ui.min.js"></script>';
		echo '<script src="js/jquery.ui.menubar.js"></script>';
		echo '<script src="' . versioned_asset('js/labels_' . get_lang_code($_lang) . '.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/common.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/md5.js') . '"></script>';
		echo '<script src="' . versioned_asset('js/mr.js') . '"></script>';
		echo '<link rel="stylesheet" href="jquery-ui.css" />';
		
		echo '<meta property="og:title" content="' . PRODUCT_NAME . '" />';
		echo '<meta property="og:type" content="activity" />';
		echo '<meta property="og:url" content="' . PRODUCT_URL . '" />';
		echo '<meta property="og:site_name" content="' . PRODUCT_NAME . '" />';
		echo '<meta property="fb:admins" content="' . PRODUCT_FB_ADMINS . '" />';
		
		echo '<link rel="stylesheet" href="' . versioned_asset('desktop.css') . '" type="text/css" media="screen" />';
		echo '<link rel="stylesheet" href="' . versioned_asset('common.css') . '" type="text/css" media="screen" />';
		echo '<link rel="stylesheet" href="' . versioned_asset('site.css') . '" type="text/css" />';
		$this->add_headers();
		show_back_tab_script();
		echo '</head>';
		
		$uri = get_page_url();
		if (count($_POST) == 0)
		{
			set_back_tab_page($this->_title, $uri);
		}

		$body_class = $this->body_class();
		echo $body_class == '' ? '<body>' : '<body class="' . $body_class . '">';
		echo '<a class="skip" href="#main">' . get_label('Skip to content') . '</a>';

		$menu = PageBase::get_main_menu();

		echo '<header class="hd"><div class="wrap">';
		if ($this->_locked && $this->_admin)
		{
			echo '<a class="hd-lock" onclick="mr.lockSite(false)" title="The site is locked">' . PageBase::icon('tool') . '</a>';
		}
		echo '<a class="brand" href="index.php?bck=0" title="' . get_label('Home') . '"><span class="wm-a">Mafia</span><span class="wm-b">Ratings</span></a>';

		echo '<nav class="nav" aria-label="' . get_label('Menu') . '">';
		PageBase::show_nav_items($menu);
		echo '</nav>';

		echo '<div class="hd-tools">';
		echo '<button type="button" class="search-btn" data-open-search aria-label="' . get_label('Search') . '" title="' . get_label('Search') . ' (Ctrl+K)">' . PageBase::icon('search') . '<span>' . get_label('Search') . '</span><kbd>/</kbd></button>';
		if ($_profile != NULL)
		{
			// What can be made on the site - a game day, a tournament, a club - chosen on
			// create.php, which then makes it step by step. Like the logo and Play, it starts the history
			// of the pages visited anew (bck=0): what is made is not a step back from where one was.
			echo '<a class="btn-new" href="create.php?bck=0" title="' . get_label('Create') . '">' . PageBase::icon('plus') . '<span>' . get_label('Create') . '</span></a>';
			echo '<a class="btn-create" href="game.php?bck=0" title="' . get_label('The game') . '">' . PageBase::icon('play') . '<span>' . get_label('Play') . '</span></a>';
		}

		if ($_session_state == SESSION_NO_USER || $_session_state == SESSION_LOGIN_FAILED || $_profile == NULL)
		{
			// A visitor has neither Create nor Play, so the languages fit the row. For a user they
			// are in the menu of the avatar: the row keeps the words of its buttons and the field
			// of the search instead.
			PageBase::show_lang_switch();
			echo '<div class="nav-more hd-login">';
			echo '<button type="button" class="btn-login" aria-expanded="false">' . PageBase::icon('user') . '<span>' . get_label('Login') . '</span></button>';
			echo '<div class="menu menu-right login-panel" hidden>';
			echo '<form action="javascript:login()">';
			echo '<label>' . get_label('Login') . '<input id="header-username" autocomplete="username"></label>';
			echo '<label>' . get_label('Password') . '<input type="password" id="header-password" autocomplete="current-password"></label>';
			echo '<label class="chk"><input type="checkbox" id="header-remember" checked> ' . get_label('remember me') . '</label>';
			echo '<button type="submit" class="btn">' . get_label('Login') . '</button>';
			echo '</form>';
			$oauth_buttons = oauth_buttons_html();
			if ($oauth_buttons != '')
			{
				echo '<div class="oauth-btns">' . $oauth_buttons . '</div>';
			}
			echo '<div class="menu-sep"></div>';
			echo '<a href="javascript:mr.resetPassword()">' . get_label('I forgot my password. Please help me!') . '</a>';
			echo '<a href="javascript:mr.createAccount()">' . get_label('Create user account') . '</a>';
			echo '</div></div>';
		}
		else
		{
			// The bell of the notifications (notifications.php), with the number of those not read yet.
			$unread = $this->bell_unread();
			$bell_title = $unread > 0 ? get_label('Notifications') . ': ' . $unread : get_label('Notifications');
			echo '<a class="hd-bell" href="notifications.php" title="' . $bell_title . '" aria-label="' . $bell_title . '">' . PageBase::icon('bell');
			if ($unread > 0)
			{
				echo '<span class="hd-badge">' . ($unread > 99 ? '99+' : $unread) . '</span>';
			}
			echo '</a>';
			echo '<div class="nav-more hd-user">';
			echo '<button type="button" class="hd-avatar" aria-expanded="false" title="' . $_profile->user_name . '">';
			// A player with no picture of their own wears their initials here as they do everywhere
			// else - card_avatar_of() draws whichever it is. The drawing of a man in a hat that used
			// to stand here says nothing about whose account it is, and it was the only place left
			// on the site that still showed it.
			$this->user_pic->set($_profile->user_id, $_profile->user_name, $_profile->user_flags, $_profile->user_icon);
			echo card_avatar_of($this->user_pic, $_profile->user_id, $_profile->user_name, '');
			echo '</button>';
			echo '<div class="menu menu-right" hidden>';
			echo '<div class="menu-who">' . $_profile->user_name . '</div>';
			echo '<div class="menu-lang"><span>' . get_label('Language') . '</span>';
			PageBase::show_lang_switch();
			echo '</div>';
			echo '<a href="user_info.php?id=' . $_profile->user_id . '">' . PageBase::icon('user') . '<span>' . get_label('My page') . '</span></a>';
			echo '<a href="javascript:mr.editUser(' . $_profile->user_id . ')">' . PageBase::icon('edit') . '<span>' . get_label('My account') . '</span></a>';
			echo '<a href="javascript:mr.changePassword()">' . PageBase::icon('lock') . '<span>' . get_label('Change password') . '</span></a>';
			if ($_profile->user_accounts_count > 1)
			{
				echo '<a href="merge_user.php?id=' . $_profile->user_id . '" title="' . get_label('Merge accounts with the same email to current account.') . '">' . PageBase::icon('merge') . '<span>' . get_label('Merge my accounts') . '</span></a>';
			}
			// Logging out with the account, over the clubs: under them it went as far down as a player had clubs.
			echo '<div class="menu-sep"></div>';
			echo '<a href="javascript:logout()">' . PageBase::icon('exit') . '<span>' . get_label('Log out') . '</span></a>';
			$clubs_shown = false;
			foreach ($_profile->clubs as $c)
			{
				if (($c->club_flags & CLUB_FLAG_CLOSED) != 0)
				{
					continue;
				}
				if (!$clubs_shown)
				{
					echo '<div class="menu-sep"></div><div class="menu-label">' . get_label('My clubs') . '</div>';
					$clubs_shown = true;
				}
				echo '<a class="menu-club" href="club_main.php?id=' . $c->id . '">';
				$this->club_pic->set($c->id, $c->name, $c->club_flags, $c->club_icon);
				$this->club_pic->show(ICONS_DIR, false, 22);
				echo '<span>' . $c->name . '</span></a>';
			}
			echo '</div></div>';
		}

		echo '<button type="button" class="burger" aria-expanded="false" aria-controls="drawer" aria-label="' . get_label('Menu') . '">' . PageBase::icon('menu') . '</button>';
		echo '</div>'; // hd-tools
		echo '</div></header>';

		// The same menu, for a screen too narrow for the row in the header.
		echo '<div class="drawer" id="drawer" hidden><div class="drawer-scrim" data-close></div>';
		echo '<div class="drawer-panel" role="dialog" aria-modal="true" aria-label="' . get_label('Menu') . '" tabindex="-1">';
		echo '<div class="drawer-top"><a class="brand" href="index.php?bck=0"><span class="wm-a">Mafia</span><span class="wm-b">Ratings</span></a>';
		echo '<button type="button" class="drawer-close" data-close aria-label="' . get_label('Close') . '">' . PageBase::icon('close') . '</button></div>';
		echo '<nav class="drawer-body">';
		if ($_profile != NULL)
		{
			echo '<a class="btn drawer-create" href="game.php?bck=0">' . PageBase::icon('play') . '<span>' . get_label('Play') . '</span></a>';
			echo '<a class="btn ghost drawer-create" href="create.php?bck=0">' . PageBase::icon('plus') . '<span>' . get_label('Create') . '</span></a>';
		}
		PageBase::show_drawer_items($menu);
		echo '</nav>';
		echo '<div class="drawer-foot"><span>' . get_label('Language') . '</span>';
		PageBase::show_lang_switch();
		echo '</div></div></div>';

		PageBase::show_search_dialog();

		echo '<main id="main" tabindex="-1">';

		$this->_state = PAGE_STATE_HEADER;

		switch ($_session_state)
		{
/*			case SESSION_TIMEOUT:
				echo get_label('[0], your session has been expired. Please login to continue', cut_long_name($_profile->user_name, 110)) . ':<br>';
				echo '<input type="hidden" id="header-username" value="' . $_profile->user_name . '">';
				echo 'Password:&nbsp;<input type="password" id="header-password"><br>';
				echo '<input type="checkbox" id="header-remember" checked> ' . get_label('remember me') . '<br>';
				echo '<input value="Login" type="submit" class="btn norm" onclick="login()">';
				return false;*/
			case SESSION_LOGIN_FAILED:
				throw new FatalExc(get_label('Login attempt failed. Wrong username or password.'));
		}
	}

	final function show_footer()
	{
		if ($this->_state != PAGE_STATE_HEADER)
		{
			return;
		}

		if ($this->_content_open)
		{
			echo '</div>';
			$this->_content_open = false;
		}
		echo '</main>';

		echo '<footer class="ft"><div class="wrap">';
		echo '<a class="brand" href="index.php?bck=0"><span class="wm-a">Mafia</span><span class="wm-b">Ratings</span></a>';
		echo '<nav class="ft-nav">';
		foreach (PageBase::get_main_menu() as $item)
		{
			if (!is_null($item->page) && is_null($item->submenu))
			{
				echo '<a href="' . $item->page . '">' . $item->text . '</a>';
			}
		}
		echo '</nav>';
		echo '<p class="ft-note">&copy; ' . date('Y') . ' ' . PRODUCT_NAME . ' &middot; <a href="privacy.php">' . get_label('Privacy policy') . '</a>';
		if (REQUEST_PROFILING > 0)
		{
			echo ' &middot; ' . number_format(microtime(true) - $this->start, 3) . ' sec';
		}
		echo '</p>';
		echo '</div></footer>';

		// Keeps a row of tabs to one row, with a menu for those that do not fit - see tabs.js.
		echo '<script src="' . versioned_asset('tabs.js') . '"></script>';
		// The header: its menus, the drawer, the language - see site.js.
		echo '<script src="' . versioned_asset('site.js') . '"></script>';
		echo '<div id="dlg"></div>';
		echo '<div id="loading"><img style="margin-top:20px;z-index:2147483647;" src="images/loading.gif" alt="' . get_label('Loading..') . '"/><h4>' . get_label('Please wait..') . '</h4></div>';
		echo '</body></html>';
		$this->_state = PAGE_STATE_FOOTER;
	}

	// The menu of the whole site, in the header, the drawer and the footer. Items with a submenu
	// are the dropdowns; a NULL page in a submenu is a separator.
	static function get_main_menu()
	{
		global $_profile;

		$ccc = '';
		if (isset($_REQUEST['ccc']))
		{
			$ccc = '?ccc=' . urlencode($_REQUEST['ccc']);
		}

		$menu = array
		(
			new MenuItem('ratings.php' . $ccc, get_label('Ratings'), get_label('Players ratings')),
			new MenuItem('tournaments.php' . $ccc, get_label('Tournaments'), get_label('Tournaments history')),
			new MenuItem('series.php', get_label('Series'), get_label('Series history')),
			new MenuItem('leagues.php' . $ccc, get_label('Leagues'), get_label('Leagues list')),
			new MenuItem('clubs.php' . $ccc, get_label('Clubs'), get_label('Clubs list')),
			// The games are under More: the row of the header keeps room for the words of its
			// buttons and for the field of the search.
			new MenuItem('#more', get_label('More'), NULL, array
			(
				new MenuItem('games.php' . $ccc, get_label('Games'), get_label('List of all played games')),
				new MenuItem('events.php' . $ccc, get_label('Events'), get_label('Events history')),
				new MenuItem('place_countries.php', get_label('Countries'), get_label('Countries list')),
				new MenuItem('place_cities.php' . $ccc, get_label('Cities'), get_label('Cities list')),
				new MenuItem('broadcasts.php', get_label('Broadcasts'), get_label('Broadcasts from various events.')),
				new MenuItem('seatings.php', get_label('Seatings'), get_label('Seating arrangements')),
				new MenuItem(NULL, get_label('Stats'), NULL),
				new MenuItem('stats.php' . $ccc, get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.', PRODUCT_NAME)),
				new MenuItem('town_wins.php' . $ccc, get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.')),
				new MenuItem('by_numbers.php' . $ccc, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.')),
				new MenuItem('player_compare.php', get_label('Compare players'), get_label('Compare two players: how each of them plays, and how they play together.')),
				new MenuItem('nominations.php' . $ccc, get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.')),
				new MenuItem('referees.php' . $ccc, get_label('Referees'), get_label('Referees statistics')),
				new MenuItem('competition.php' . $ccc, get_label('Competition chart'), get_label('Competition chart at the top of the rating.')),
				new MenuItem(NULL, get_label('Resources'), NULL),
				new MenuItem('rules.php', get_label('Rulebook'), get_label('Rules of the game in [0]', PRODUCT_NAME)),
				new MenuItem('photo_albums.php' . $ccc, get_label('Photos'), get_label('Photo albums')),
				new MenuItem('videos.php' . $ccc, get_label('Videos'), get_label('Videos from various events.')),
			)),
		);

		// What only an administrator manages is not in this menu: it is the menu "≡" on the band of
		// every page of the whole site - see get_admin_menu().

		// A page picked from the menu of the site starts the way over: bck=0 empties the list the
		// button "Back" goes through (see include/session.php), so it does not lead back into
		// wherever one happened to be before.
		foreach ($menu as $item)
		{
			$item->page = PageBase::menu_url($item->page);
			if (!is_null($item->submenu))
			{
				foreach ($item->submenu as $sub)
				{
					$sub->page = PageBase::menu_url($sub->page);
				}
			}
		}
		return $menu;
	}

	private static function menu_url($page)
	{
		if (is_null($page) || $page == '' || $page[0] == '#')
		{
			return $page;
		}
		return $page . (strpos($page, '?') === false ? '?' : '&') . 'bck=0';
	}

	// Is this item the page being shown? Compares the script names, not the parameters.
	private static function is_current_page($page)
	{
		if (is_null($page) || $page == '' || $page[0] == '#')
		{
			return false;
		}
		$script = basename(strtolower(get_page_name()));
		$pos = strpos($page, '?');
		$item_script = strtolower($pos === false ? $page : substr($page, 0, $pos));
		return $item_script == $script;
	}

	private static function is_current_menu($item)
	{
		if (PageBase::is_current_page($item->page))
		{
			return true;
		}
		if (!is_null($item->submenu))
		{
			foreach ($item->submenu as $sub)
			{
				if (PageBase::is_current_page($sub->page))
				{
					return true;
				}
			}
		}
		return false;
	}

	private static function show_menu_link($item, $class = NULL)
	{
		echo '<a href="' . $item->page . '"';
		if ($class != NULL)
		{
			echo ' class="' . $class . '"';
		}
		if ($item->title != NULL)
		{
			echo ' title="' . htmlspecialchars($item->title, ENT_QUOTES) . '"';
		}
		if ($item->new_window)
		{
			echo ' target="_blank"';
		}
		if (PageBase::is_current_page($item->page))
		{
			echo ' aria-current="page"';
		}
		echo '><span>' . $item->text . '</span></a>';
	}

	// The items of a dropdown: links, and separators that may carry the name of the group after them.
	private static function show_dropdown_items($submenu)
	{
		$first = true;
		foreach ($submenu as $sub)
		{
			if (is_null($sub->page))
			{
				if (!$first)
				{
					echo '<div class="menu-sep" role="separator"></div>';
				}
				if (!empty($sub->text))
				{
					echo '<div class="menu-label">' . $sub->text . '</div>';
				}
			}
			else
			{
				PageBase::show_menu_link($sub);
			}
			$first = false;
		}
	}

	// A row of links with dropdowns: the header's navigation, and the tabs of the clubs, events,
	// tournaments... (see show_menu()).
	static function show_nav_items($menu)
	{
		foreach ($menu as $item)
		{
			if (is_null($item->page))
			{
				continue;
			}
			if (is_null($item->submenu))
			{
				PageBase::show_menu_link($item);
				continue;
			}
			echo '<div class="nav-more' . (PageBase::is_current_menu($item) ? ' is-active' : '') . '">';
			echo '<button type="button" aria-expanded="false">' . $item->text . PageBase::icon('chevron') . '</button>';
			echo '<div class="menu" hidden>';
			PageBase::show_dropdown_items($item->submenu);
			echo '</div></div>';
		}
	}

	// The menu on a narrow screen. "More" exists only because the row of the header has no room: in the
	// drawer, which has, its first items join the sections of the site, and each label inside it -
	// "Reports", "Resources", "Management" - starts a group of its own.
	private static function show_drawer_items($menu)
	{
		echo '<div class="drawer-group">';
		echo '<a class="dl" href="index.php"><span>' . get_label('Home') . '</span></a>';
		foreach ($menu as $item)
		{
			if (!is_null($item->page) && is_null($item->submenu))
			{
				PageBase::show_menu_link($item, 'dl');
			}
		}
		foreach ($menu as $item)
		{
			if (is_null($item->submenu))
			{
				continue;
			}
			// The items of "More" before its first label are sections of the site like the others;
			// any other submenu opens a group under its own name.
			if ($item->page != '#more')
			{
				echo '</div><div class="drawer-group"><div class="drawer-label">' . $item->text . '</div>';
			}
			foreach ($item->submenu as $sub)
			{
				if (!is_null($sub->page))
				{
					PageBase::show_menu_link($sub, 'dl');
				}
				else if (!empty($sub->text))
				{
					echo '</div><div class="drawer-group"><div class="drawer-label">' . $sub->text . '</div>';
				}
			}
		}
		echo '</div>';
	}

	private static function show_lang_switch()
	{
		global $_lang;

		echo '<div class="lang" role="group" aria-label="' . get_label('Language') . '">';
		$lang = LANG_NO;
		while (($lang = get_next_lang($lang, LANG_ALL_VISUAL)) != LANG_NO)
		{
			$code = get_lang_code($lang);
			echo '<button type="button" onclick="mr.browserLangChange(\'' . $code . '\')" aria-pressed="' . ($lang == $_lang ? 'true' : 'false') . '" title="' . get_lang_str($lang) . '">' . get_short_lang_str($lang) . '</button>';
		}
		echo '</div>';
	}

	// The search of the header: a dialog with one field, filled as one types from
	// api/control/search.php by site.js. The words the script needs are given to it here, in
	// the language of the page.
	private static function show_search_dialog()
	{
		$words = array(
			'player' => get_label('Players'),
			'club' => get_label('Clubs'),
			'tournament' => get_label('Tournaments'),
			'league' => get_label('Leagues'),
			'series' => get_label('Series'),
			'none' => get_label('Nothing found.'),
			'short' => get_label('Type at least two letters.'),
			'error' => get_label('The search failed. Please try again.'));
		echo '<div class="search-dlg" id="search" hidden data-words="' . htmlspecialchars(json_encode($words), ENT_QUOTES, 'UTF-8') . '">';
		echo '<div class="drawer-scrim" data-close></div>';
		echo '<div class="search-box" role="dialog" aria-modal="true" aria-label="' . get_label('Search') . '">';
		echo '<div class="search-field">' . PageBase::icon('search');
		echo '<input type="search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="search-results" autocomplete="off" spellcheck="false"';
		echo ' placeholder="' . get_label('Find a player, club or tournament') . '" aria-label="' . get_label('Find a player, club or tournament') . '">';
		echo '<button type="button" class="search-close" data-close aria-label="' . get_label('Close') . '">Esc</button></div>';
		echo '<ul class="search-results" id="search-results" role="listbox" aria-label="' . get_label('Search') . '"></ul>';
		echo '<div class="search-hint">' . get_label('[0] to choose, Enter to open, Esc to close', '&uarr;&darr;') . '</div>';
		echo '</div></div>';
	}

	// The few line icons the header needs, drawn inline so that they take the colour of the text.
	static function icon($name)
	{
		switch ($name)
		{
		case 'search':
			$path = '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>';
			break;
		case 'bell':
			$path = '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 21a2 2 0 0 0 4 0"/>';
			break;
		case 'play':
			$path = '<path d="M7 5v14l11-7z"/>';
			break;
		case 'pause':
			$path = '<path d="M8 5v14M16 5v14"/>';
			break;
		case 'user':
			$path = '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>';
			break;
		case 'menu':
			$path = '<path d="M4 7h16M4 12h16M4 17h16"/>';
			break;
		case 'close':
			$path = '<path d="M6 6l12 12M18 6L6 18"/>';
			break;
		case 'chevron':
			$path = '<path d="M6 9l6 6 6-6"/>';
			break;
		case 'chev-l':
			$path = '<path d="M15 6l-6 6 6 6"/>';
			break;
		case 'chev-r':
			$path = '<path d="M9 6l6 6-6 6"/>';
			break;
		case 'cal':
			$path = '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>';
			break;
		case 'pin':
			$path = '<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>';
			break;
		case 'users':
			$path = '<circle cx="9" cy="8.5" r="3.3"/><path d="M2.8 19.5c0-3.3 2.8-5.3 6.2-5.3s6.2 2 6.2 5.3"/><path d="M15.5 5.6a3.2 3.2 0 0 1 0 6M17.6 14.5c2.2.6 3.6 2.4 3.6 5"/>';
			break;
		case 'layers':
			$path = '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>';
			break;
		case 'trophy':
			$path = '<path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4v1.5A3.5 3.5 0 0 0 7.5 11M17 6h3v1.5a3.5 3.5 0 0 1-3.5 3.5M12 14v3.5M8.5 20.5h7"/>';
			break;
		case 'link':
			$path = '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>';
			break;
		case 'coin':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M14.8 9.2c-.5-1-1.6-1.6-2.8-1.6-1.6 0-2.8.9-2.8 2.2 0 3 5.8 1.5 5.8 4.4 0 1.3-1.3 2.2-3 2.2-1.3 0-2.5-.6-3-1.7M12 6v1.6M12 16.4V18"/>';
			break;
		case 'lang':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.5 5.3 3.5 8.5s-1.1 6.1-3.5 8.5c-2.4-2.4-3.5-5.3-3.5-8.5s1.1-6.1 3.5-8.5z"/>';
			break;
		case 'status':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>';
			break;
		case 'video':
			$path = '<rect x="3" y="6" width="13" height="12" rx="2.5"/><path d="M16 10.5l5-3v9l-5-3z"/>';
			break;
		case 'photo':
			$path = '<rect x="3.5" y="5" width="17" height="14" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 15.5l-4.5-4.5-8 8"/>';
			break;
		case 'plus':
			$path = '<path d="M12 5v14M5 12h14"/>';
			break;
		case 'globe':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.5 5.3 3.5 8.5s-1.1 6.1-3.5 8.5c-2.4-2.4-3.5-5.3-3.5-8.5s1.1-6.1 3.5-8.5z"/>';
			break;
		// The icons of the menus "≡" (see manage_menu()).
		case 'edit':
			$path = '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13 7l4 4"/>';
			break;
		case 'trash':
			$path = '<path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13M10 11v5M14 11v5"/>';
			break;
		case 'restore':
			$path = '<path d="M4 9h11a5 5 0 0 1 0 10H8"/><path d="M8 5L4 9l4 4"/>';
			break;
		case 'screen':
			$path = '<rect x="3" y="4.5" width="18" height="12" rx="2"/><path d="M8 20h8M12 16.5V20"/>';
			break;
		case 'download':
			$path = '<path d="M12 4v11M7.5 10.5L12 15l4.5-4.5"/><path d="M4.5 19.5h15"/>';
			break;
		case 'lock':
			$path = '<rect x="4.5" y="10.5" width="15" height="9.5" rx="2.2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>';
			break;
		case 'merge':
			$path = '<path d="M5.5 4.5v3c0 2.5 2 4.5 4.5 4.5h9.5"/><path d="M5.5 19.5v-3c0-2.5 2-4.5 4.5-4.5"/><path d="M16 8.5L19.5 12 16 15.5"/>';
			break;
		case 'exit':
			$path = '<path d="M13.5 4.5H6.5a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h7"/><path d="M10.5 12H20M16.5 8.5L20 12l-3.5 3.5"/>';
			break;
		case 'user-x':
			$path = '<circle cx="10" cy="7.5" r="3.8"/><path d="M3 20.5c0-3.8 3.4-5.8 7-5.8 1 0 1.9.2 2.7.5"/><path d="M15.5 15l5.5 5.5M21 15l-5.5 5.5"/>';
			break;
		case 'flag':
			$path = '<path d="M6 21V4.5"/><path d="M6 5.5h11.5l-2.4 3.8 2.4 3.8H6z"/>';
			break;
		case 'warn-minus':
			$path = '<path d="M12 4l9 16H3z"/><path d="M9.2 15.2h5.6"/>';
			break;
		case 'tech-foul-minus':
			$path = '<path d="M12 4l9 16H3z"/><path d="M12.8 8.2L10.6 12.2h1.5l-.4 2.6 2.3-4h-1.5z" fill="currentColor" stroke="none"/><path d="M9.7 17.3h4.6"/>';
			break;
		case 'tech-foul':
			$path = '<path d="M12 4l9 16H3z"/><path d="M13.4 9.8L10.4 15h1.9l-.5 3.4 3-5.2h-1.9z" fill="currentColor" stroke="none"/>';
			break;
		case 'dots':
			$path = '<circle cx="5.5" cy="12" r="1.7" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.7" fill="currentColor" stroke="none"/><circle cx="18.5" cy="12" r="1.7" fill="currentColor" stroke="none"/>';
			break;
		case 'expand':
			$path = '<path d="M9 4.5H4.5V9M15 4.5h4.5V9M15 19.5h4.5V15M9 19.5H4.5V15"/>';
			break;
		case 'ban':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M6.3 6.3l11.4 11.4"/>';
			break;
		case 'table':
			$path = '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><path d="M3.5 9.5h17M3.5 14.5h17M9 4.5v15"/>';
			break;
		case 'settings':
			$path = '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>';
			break;
		case 'star':
			$path = '<path d="M12 3.8l2.5 5.1 5.6.8-4 3.9 1 5.6-5.1-2.7-5.1 2.7 1-5.6-4-3.9 5.6-.8z"/>';
			break;
		case 'pair':
			$path = '<circle cx="9" cy="12" r="5"/><circle cx="15" cy="12" r="5"/>';
			break;
		case 'book':
			$path = '<path d="M5 18V6.5A2.5 2.5 0 0 1 7.5 4H19v13H7.5A2.5 2.5 0 0 0 5 19.5 2.5 2.5 0 0 0 7.5 22H19v-5"/>';
			break;
		case 'sound':
			$path = '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11"/>';
			break;
		case 'log':
			$path = '<path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>';
			break;
		case 'broadcast':
			$path = '<circle cx="12" cy="12" r="2"/><path d="M8.5 8.5a5 5 0 0 0 0 7M15.5 8.5a5 5 0 0 1 0 7M5.6 5.6a9 9 0 0 0 0 12.8M18.4 5.6a9 9 0 0 1 0 12.8"/>';
			break;
		case 'megaphone':
			$path = '<path d="M4 10v4h3l9 5V5L7 10z"/><path d="M7 14l1.5 5.5h2.5L10 15M19 10a2.5 2.5 0 0 1 0 4"/>';
			break;
		case 'building':
			$path = '<path d="M3.5 20.5h17M5.5 20.5V9l6.5-4.5L18.5 9v11.5"/><path d="M10 20.5v-5h4v5"/>';
			break;
		case 'grid':
			$path = '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>';
			break;
		case 'swap':
			$path = '<path d="M4 8h15l-3.5-3.5M20 16H5l3.5 3.5"/>';
			break;
		case 'map':
			$path = '<path d="M9 4.5l-5 2v13l5-2 6 2 5-2v-13l-5 2z"/><path d="M9 4.5v13M15 6.5v13"/>';
			break;
		case 'alert':
			$path = '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/>';
			break;
		case 'bug':
			$path = '<rect x="7.5" y="7" width="9" height="13" rx="4.5"/><path d="M12 11v9M9.5 4.5L11 7M14.5 4.5L13 7M4 12h3.5M16.5 12H20M4.5 18l3-1.5M19.5 18l-3-1.5"/>';
			break;
		case 'copy':
			$path = '<rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2"/><path d="M15.5 8.5V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7.5a2 2 0 0 0 2 2h2.5"/>';
			break;
		case 'tool':
			$path = '<path d="M14.5 4.5a4.5 4.5 0 0 0 5 5.9L11 19a2.1 2.1 0 0 1-3-3l8.6-8.5a4.5 4.5 0 0 1-2.1-3z"/>';
			break;
		case 'up':
			$path = '<path d="M12 19V5M6 11l6-6 6 6"/>';
			break;
		case 'award':
			$path = '<circle cx="12" cy="9" r="5.5"/><path d="M8.5 13.5L7 21l5-2.5 5 2.5-1.5-7.5"/>';
			break;
		// The icons of the buttons that wore the pictures of the old look (see image_icon()).
		case 'refresh':
			$path = '<path d="M20 4.5V9h-4.5"/><path d="M19.2 15a7.8 7.8 0 1 1-1.6-8.4L20 9"/>';
			break;
		case 'filter':
			$path = '<path d="M4 5h16l-6.2 7.5V19l-3.6-1.8v-4.7z"/>';
			break;
		case 'filter-off':
			$path = '<path d="M4 5h16l-6.2 7.5V19l-3.6-1.8v-4.7z"/><path d="M3.5 3.5l17 17"/>';
			break;
		case 'check':
			$path = '<path d="M5 12.5l4.5 4.5L19 7.5"/>';
			break;
		case 'reply':
			$path = '<path d="M10 7l-5 5 5 5"/><path d="M5 12h9a5 5 0 0 1 5 5v1.5"/>';
			break;
		case 'upload':
			$path = '<path d="M12 15V4M7.5 8.5L12 4l4.5 4.5"/><path d="M4.5 19.5h15"/>';
			break;
		case 'down':
			$path = '<path d="M12 5v14M6 13l6 6 6-6"/>';
			break;
		case 'fx':
			$path = '<path d="M13 4.5h-1.2A2.8 2.8 0 0 0 9 7.3v10.4a2.8 2.8 0 0 1-2.8 2.8H5M6 10h6"/><path d="M14 11.5l5 6M19 11.5l-5 6"/>';
			break;
		case 'key':
			$path = '<circle cx="8" cy="15.5" r="4"/><path d="M10.9 12.6l8.6-8.6M16 7.5l2.5 2.5M13.8 9.7l2 2"/>';
			break;
		case 'shield':
			$path = '<path d="M12 3.5l7 2.8v5.2c0 4.3-3 7.6-7 9-4-1.4-7-4.7-7-9V6.3z"/>';
			break;
		case 'briefcase':
			$path = '<rect x="3.5" y="7.5" width="17" height="12" rx="2"/><path d="M9 7.5v-2A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5v2M3.5 12.5h17"/>';
			break;
		case 'whistle':
			$path = '<circle cx="9.5" cy="14" r="5.5"/><path d="M13 9.8l7.5-1.8v4.2l-5.3 1.1"/><circle cx="9.5" cy="14" r="1.2"/>';
			break;
		case 'info':
			$path = '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.8h.01"/>';
			break;
		case 'send': // a paper plane - Telegram
			$path = '<path d="M21 3.5L3 10.8l6.6 2.6L12.2 20z"/><path d="M9.6 13.4L21 3.5"/>';
			break;
		default:
			return '';
		}
		return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg>';
	}

	// The mark of a permission in a column of them - the player, the referee, the manager, the admin
	// (USER_PERM_*) - with its name as the title unless $title says more. 0 is a gap as wide, for a
	// permission not had, so that the marks line up down the column.
	static function perm_icon($perm, $title = NULL)
	{
		switch ($perm)
		{
		case USER_PERM_PLAYER:
			$icon = 'user';
			$name = get_label('Player');
			break;
		case USER_PERM_REFEREE:
			$icon = 'whistle';
			$name = get_label('Referee');
			break;
		case USER_PERM_MANAGER:
			$icon = 'briefcase';
			$name = get_label('Manager');
			break;
		case USER_PERM_ADMIN:
			$icon = 'shield';
			$name = get_label('Admin');
			break;
		default:
			return '<span class="perm"></span>';
		}
		return '<span class="perm" title="' . (is_null($title) ? $name : $title) . '">' . PageBase::icon($icon) . '</span>';
	}

	// The menu of a club, an event, a tournament... shown as the row of tabs under its name.
	// $id is kept for the callers; nothing looks for it any more.
	static function show_menu($menu, $id = 'menubar')
	{
		echo '<nav class="tabs"><div class="tabs-inner">';
		PageBase::show_nav_items($menu);
		echo '</div></nav>';
	}

	// What a piece of code prints, as a string - for the parts of an entity's heading drawn by
	// functions that print (Picture::show, the buttons of a club or a tournament).
	static function capture($print)
	{
		ob_start();
		try
		{
			$print();
		}
		catch (Exception $e)
		{
			ob_end_clean();
			throw $e;
		}
		return ob_get_clean();
	}

	// The site a web address is on, for showing the address short: "mafiaclub.com".
	static function url_host($url)
	{
		$host = parse_url($url, PHP_URL_HOST);
		if (empty($host))
		{
			return $url;
		}
		return preg_replace('#^www\.#', '', $host);
	}

	// A small picture with a name, linking to its page: the club of a tournament, the series it
	// is in. $name defaults to the picture's own.
	static function entity_link($pic, $name = NULL, $url = NULL)
	{
		if (is_null($name))
		{
			$name = $pic->title();
		}
		if (is_null($url))
		{
			$url = $pic->hyperlink();
		}
		return '<a class="ent" href="' . $url . '">' . PageBase::capture(function() use ($pic) { $pic->show(ICONS_DIR, false, 22, 22); }) . '<span>' . $name . '</span></a>';
	}

	// The kinds of entries of a menu "≡", in the order they come in it - from what is done most often
	// to what is done least. See manage_menu(). Kinds in the same ten go together, with no line
	// between them: a menu of lines around single entries is a list of lines.
	const MENU_PLAY = 10;    // playing the game, bringing back what was deleted
	const MENU_EDIT = 11;    // editing it in a dialog
	const MENU_LEAD = 20;    // the page it is prepared or managed on
	const MENU_PAGES = 30;   // the pages it is managed on
	const MENU_OTHER = 40;   // any other button
	const MENU_SCREEN = 45;  // the screen of the hall: opened on the night, from the computer by the screen, once
	const MENU_STATE = 50;   // finishing it, or extending it
	const MENU_DANGER = 51;  // deleting or closing it

	// The menu "≡" on the band and on the cards of the lists: what can be done with an entity. It is
	// made of its buttons - edit, delete, play the game... -, the page it is prepared or managed on
	// ($lead, a MenuItem or NULL), and the pages it is managed on ($items, MenuItems as in a dropdown:
	// a NULL page is a separator, with the name of the group after it if it has text). $buttons is
	// what the show_*_buttons() functions print: <button onclick="..." title="..."><img
	// src="images/..."></button> each, and a transparent picture holding the place when there is
	// none. Anything else in it - not a button of that shape - is returned as it is, before the
	// menu. '' when there is nothing at all.
	//
	// The entries go by kind, in the groups the MENU_* above make: playing and editing; the page it
	// is prepared or managed on; the pages it is managed on, in the groups they are given in; the
	// other buttons and the screen of the hall; finishing it and last, in red, deleting it. Every
	// entry has an icon: a button the line icon that stands for its picture (image_icon()), the
	// page it is prepared on 'settings', the pages the one their MenuItem names. An entry with none
	// keeps the place of one, so that the words of all of them start in one column.
	//
	// The menu is opened from the lists as well as from the page of the entity, so every page it
	// leads to leads back (bck=1).
	static function manage_menu($buttons, $items, $lead = NULL)
	{
		$rest = trim(preg_replace('#<img src="images/transp.png"[^>]*>#', '', $buttons));
		$groups = array();
		// A button holds one picture: a line icon of the site (icon()), or one of images/*.png the
		// buttons of the old look wore.
		if (preg_match_all('#<button\b([^>]*)>\s*(?:<img\b[^>]*\bsrc="images/([^"]+)"[^>]*>|(<svg class="ic"[^>]*>.*?</svg>))\s*</button>#s', $rest, $matches, PREG_SET_ORDER))
		{
			foreach ($matches as $m)
			{
				if (!preg_match('#\bonclick="([^"]*)"#', $m[1], $onclick))
				{
					continue;
				}
				$icon = (isset($m[3]) && $m[3] != '') ? PageBase::svg_icon_name($m[3]) : PageBase::image_icon($m[2]);
				if (is_null($icon))
				{
					continue;
				}
				$rest = str_replace($m[0], '', $rest);
				// The page the entity is prepared or managed on has the fields of the entity as its
				// first tab, so the button that edited them in a dialog goes.
				if (!is_null($lead) && $icon == 'edit' && preg_match('#^mr\.edit[A-Za-z]*\(#', $onclick[1]))
				{
					continue;
				}
				$title = preg_match('#\btitle="([^"]*)"#', $m[1], $t) ? $t[1] : '';
				$groups[PageBase::menu_button_group($icon)][] = PageBase::menu_button($onclick[1], $icon, $title);
			}
		}
		$rest = trim($rest);

		$current = false;
		if (!is_null($lead))
		{
			$current = PageBase::is_current_page($lead->page);
			$item = clone PageBase::menu_item_back($lead);
			if (is_null($item->icon))
			{
				$item->icon = 'settings';
			}
			$groups[PageBase::MENU_LEAD][] = PageBase::menu_link($item);
		}
		foreach ($items as $item)
		{
			if (is_null($item->page))
			{
				$groups[PageBase::MENU_PAGES][] = '';
				if (!empty($item->text))
				{
					$groups[PageBase::MENU_PAGES][] = '<div class="menu-label">' . $item->text . '</div>';
				}
				continue;
			}
			$current = $current || PageBase::is_current_page($item->page);
			$groups[PageBase::MENU_PAGES][] = PageBase::menu_link(PageBase::menu_item_back($item));
		}

		$list = PageBase::menu_groups($groups);
		if ($list == '')
		{
			return $rest;
		}
		$label = get_label('Management');
		return $rest . '<details class="row-menu eh-menu' . ($current ? ' is-active' : '') . '"><summary title="' . $label . '" aria-label="' . $label . '">' . PageBase::icon('menu') . '</summary><div class="rm-list" role="menu">' . $list . '</div></details>';
	}

	// The entries of a menu "≡" as html. $groups is array(kind => entries), an entry the html of one
	// or '' for a line. The kinds go in the order of their numbers, with a line where the ten of the
	// number changes (see the MENU_* above); no line comes first, last or right after another.
	static function menu_groups($groups)
	{
		ksort($groups);
		$html = '';
		$ten = NULL;
		foreach ($groups as $kind => $entries)
		{
			$line = (int)($kind / 10) !== $ten;
			$ten = (int)($kind / 10);
			foreach ($entries as $entry)
			{
				if ($entry == '')
				{
					$line = true;
					continue;
				}
				if ($line && $html != '')
				{
					$html .= '<div class="menu-sep" role="separator"></div>';
				}
				$line = false;
				$html .= $entry;
			}
		}
		return $html;
	}

	// The kind of a button by its icon (see the MENU_* above).
	static function menu_button_group($icon)
	{
		switch ($icon)
		{
		case 'play':
		case 'restore':
			return PageBase::MENU_PLAY;
		case 'screen':
		case 'log':
			return PageBase::MENU_SCREEN;
		case 'edit':
			return PageBase::MENU_EDIT;
		case 'status':
			return PageBase::MENU_STATE;
		case 'trash':
			return PageBase::MENU_DANGER;
		}
		return PageBase::MENU_OTHER;
	}

	// The pictures the buttons wore in the old look - coloured, each drawn its own way - and the line
	// icons of the site standing for them now.
	private static function image_icons()
	{
		return array(
			'game.png' => 'play',
			'resume.png' => 'play',
			'details.png' => 'screen',
			'log.png' => 'log',
			'undelete.png' => 'restore',
			'undo.png' => 'restore',
			'edit.png' => 'edit',
			'delete.png' => 'trash',
			'create.png' => 'plus',
			'time.png' => 'status',
			'map.png' => 'map',
			'objection.png' => 'alert',
			'attention.png' => 'alert',
			'film.png' => 'video',
			'film-add.png' => 'video',
			'film-delete.png' => 'video',
			'video.png' => 'video',
			'photo.png' => 'photo',
			'award.png' => 'award',
			'user.png' => 'user',
			'up.png' => 'up',
			'down.png' => 'down',
			'settings.png' => 'settings',
			'refresh.png' => 'refresh',
			'merge.png' => 'merge',
			'copy.png' => 'copy',
			'reply.png' => 'reply',
			'access.png' => 'key',
			'password.png' => 'lock',
			'user_change.png' => 'swap',
			'prev.png' => 'chev-l',
			'next.png' => 'chev-r',
			'right.png' => 'chev-r',
			'clear.png' => 'close',
			'filter.png' => 'filter',
			'no_filter.png' => 'filter-off',
			'function.png' => 'fx',
			'upload_file.png' => 'upload',
			'download.png' => 'download',
			'table.png' => 'table',
			'accept.png' => 'check',
			'star.png' => 'star',
			'repairs.png' => 'tool');
	}

	// The line icon standing for a picture of the old look (image_icons()); one not known there is its
	// path, and is shown as it is.
	static function image_icon($image)
	{
		$icons = PageBase::image_icons();
		return isset($icons[$image]) ? $icons[$image] : 'images/' . $image;
	}

	// The name of a line icon by its drawing - for the code that reads buttons back out of their html
	// (manage_menu()). NULL for a drawing that is none of the icons of the buttons.
	static function svg_icon_name($svg)
	{
		static $names = NULL;
		if (is_null($names))
		{
			$names = array();
			foreach (array_unique(array_values(PageBase::image_icons())) as $name)
			{
				$names[PageBase::icon($name)] = $name;
			}
		}
		return isset($names[$svg]) ? $names[$svg] : NULL;
	}

	// A button of a menu "≡". $onclick is the script as it stands in an attribute, escaped already;
	// $icon the line icon of the button (or the path of a picture), $title its words.
	static function menu_button($onclick, $icon, $title)
	{
		$class = (PageBase::menu_button_group($icon) == PageBase::MENU_DANGER) ? ' class="danger"' : '';
		return '<button type="button" role="menuitem"' . $class . ' onclick="this.closest(\'details\').open = false; ' . $onclick . '">' . PageBase::menu_icon($icon) . '<span>' . $title . '</span></button>';
	}

	// A link of a menu "≡".
	private static function menu_link($item)
	{
		$html = '<a role="menuitem" href="' . $item->page . '"';
		if ($item->title != NULL)
		{
			$html .= ' title="' . htmlspecialchars($item->title, ENT_QUOTES) . '"';
		}
		if ($item->new_window)
		{
			$html .= ' target="_blank"';
		}
		if (PageBase::is_current_page($item->page))
		{
			$html .= ' aria-current="page"';
		}
		return $html . '>' . PageBase::menu_icon($item->icon) . '<span>' . $item->text . '</span></a>';
	}

	// The place of the icon of an entry of a menu "≡": a line icon by its name, a picture by its path,
	// or nothing.
	private static function menu_icon($icon)
	{
		$html = '';
		if (!empty($icon))
		{
			$html = (strpos($icon, '/') === false) ? PageBase::icon($icon) : '<img src="' . $icon . '" alt="">';
		}
		return '<span class="mi-ic">' . $html . '</span>';
	}

	// A copy of a link of a menu that leads back to where it was followed from (bck=1) - unless it
	// says where it goes back to itself, or is no page (a separator, an anchor, a script).
	private static function menu_item_back($item)
	{
		$page = $item->page;
		if (is_null($page) || $page == '' || $page[0] == '#' || stripos($page, 'javascript:') === 0 || preg_match('#[?&]bck=#', $page))
		{
			return $item;
		}
		$copy = clone $item;
		$copy->page = $page . (strpos($page, '?') === false ? '?' : '&') . 'bck=1';
		return $copy;
	}
	// Whose a thing of each kind can be for the user looking: for an event, a tournament, a series and
	// an address the clubs - and for a series the leagues - where they may make one, as array('c12' =>
	// name, 'l3' => name); NULL for a club and a league, which are nobody's. A kind with an empty list
	// cannot be made. create.php offers what this says, and the buttons that lead to it are shown
	// by it - see create_button().
	private static $create_owners = NULL;
	static function create_owners($type)
	{
		global $_profile, $_lang;

		if ($_profile == NULL)
		{
			return array();
		}
		if (is_null(PageBase::$create_owners))
		{
			$referee_clubs = array();
			$manager_clubs = array();
			foreach ($_profile->clubs as $club)
			{
				if (($club->club_flags & CLUB_FLAG_CLOSED) != 0)
				{
					continue;
				}
				if (($club->flags & (USER_PERM_REFEREE | USER_PERM_MANAGER)) != 0)
				{
					$referee_clubs['c' . $club->id] = $club->name;
				}
				if (($club->flags & USER_PERM_MANAGER) != 0)
				{
					$manager_clubs['c' . $club->id] = $club->name;
				}
			}
			$leagues = array();
			if ($_profile->is_admin())
			{
				$query = new DbQuery('SELECT l.id, n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & ' . $_lang . ') <> 0 WHERE (l.flags & ' . LEAGUE_FLAG_CLOSED . ') = 0 ORDER BY n.name');
			}
			else
			{
				$query = new DbQuery('SELECT l.id, n.name FROM league_managers m JOIN leagues l ON l.id = m.league_id JOIN names n ON n.id = l.name_id AND (n.langs & ' . $_lang . ') <> 0 WHERE m.user_id = ? AND (m.flags & ' . USER_PERM_MANAGER . ') <> 0 AND (l.flags & ' . LEAGUE_FLAG_CLOSED . ') = 0 ORDER BY n.name', $_profile->user_id);
			}
			while ($row = $query->next())
			{
				list($league_id, $league_name) = $row;
				$leagues['l' . $league_id] = $league_name;
			}
			PageBase::$create_owners = array(
				'event' => $referee_clubs,
				'tournament' => $manager_clubs,
				'series' => $leagues + $manager_clubs,
				'club' => NULL,
				'league' => NULL,
				'address' => $referee_clubs);
		}
		return array_key_exists($type, PageBase::$create_owners) ? PageBase::$create_owners[$type] : array();
	}

	// "Create a tournament" - a button on the band, left of its menu "≡", leading to create.php. Shown
	// only where create.php would make it: $owner ('c12', 'l3') is whose it is to be, and where the
	// user may not make one for that owner there is no button. $params fill the form in from where the
	// button is - the series a tournament goes into, the address of a game day, the league a club
	// joins; see create.php.
	static function create_button($type, $owner = NULL, $params = array())
	{
		global $_profile;

		if ($_profile == NULL)
		{
			return '';
		}
		$owners = PageBase::create_owners($type);
		if (!is_null($owners) && (count($owners) == 0 || (!is_null($owner) && !isset($owners[$owner]))))
		{
			return '';
		}
		$url = 'create.php?bck=1&type=' . $type;
		if (!is_null($owner))
		{
			$url .= '&owner=' . $owner;
		}
		foreach ($params as $name => $value)
		{
			$url .= '&' . $name . '=' . (int)$value;
		}
		switch ($type)
		{
			case 'league':
				$text = get_label('Create league');
				break;
			case 'series':
				$text = get_label('Create [0]', get_label('series~singular'));
				break;
			default:
				$text = get_label('Create [0]', get_label($type));
				break;
		}
		return '<a class="btn eh-create" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . PageBase::icon('plus') . '<span>' . $text . '</span></a>';
	}

	// What a page of an entity offers to create, on its band left of the menu "≡" - "Create a
	// tournament" on the tournaments of a club. See create_button().
	protected function create_action()
	{
		return '';
	}

	// The pages of the whole site only an administrator manages: the menu "≡" of the band of every
	// page that is not one of an entity (see show_title()).
	static function get_admin_menu()
	{
		global $_profile;

		if ($_profile == NULL || !$_profile->is_admin())
		{
			return array();
		}
		$ccc = '';
		if (isset($_REQUEST['ccc']))
		{
			$ccc = '?ccc=' . urlencode($_REQUEST['ccc']);
		}
		// What turns up to be dealt with first - games that need a look, accounts that are one
		// person -, then the users, the rules, the lists of places and money, and the machinery.
		return array
		(
			new MenuItem('game_issues.php' . $ccc, get_label('Game issues'), get_label('List of the games that have issues.'), NULL, false, 'alert'),
			new MenuItem('game_bugs.php' . $ccc, get_label('Game bugs'), get_label('List of the bug reports in the game.'), NULL, false, 'bug'),
			new MenuItem('duplicated_games.php' . $ccc, get_label('Duplicated games'), get_label('Search for duplicated games suspects.'), NULL, false, 'copy'),
			new MenuItem('duplicated_users.php' . $ccc, get_label('Duplicated users'), get_label('Merge duplicated user accounts.'), NULL, false, 'copy'),
			new MenuItem(NULL, NULL, NULL),
			new MenuItem('users.php' . $ccc, get_label('Users'), get_label('Manage [0] users', PRODUCT_NAME), NULL, false, 'users'),
			new MenuItem('pairs.php' . $ccc, get_label('Pairs'), get_label('Global pair policies'), NULL, false, 'pair'),
			new MenuItem(NULL, NULL, NULL),
			new MenuItem('scorings.php' . $ccc, get_label('Rules'), get_label('Game rules and scoring systems of [0]', PRODUCT_NAME), NULL, false, 'book'),
			new MenuItem('sounds.php' . $ccc, get_label('Game sounds'), get_label('Sounds in the game for prompting players on speech end.'), NULL, false, 'sound'),
			new MenuItem('music.php' . $ccc, get_label('Music'), get_label('The common music the game plays at night: free to play, anybody can pick it.'), NULL, false, 'sound'),
			new MenuItem(NULL, NULL, NULL),
			new MenuItem('countries.php' . $ccc, get_label('Countries'), get_label('Manage countries'), NULL, false, 'globe'),
			new MenuItem('cities.php' . $ccc, get_label('Cities'), get_label('Manage cities'), NULL, false, 'pin'),
			new MenuItem('currencies.php' . $ccc, get_label('Currencies'), get_label('Manage currencies'), NULL, false, 'coin'),
			new MenuItem(NULL, NULL, NULL),
			new MenuItem('maintenance_tasks.php' . $ccc, get_label('Maintenance tasks'), get_label('Manage recuring maintanance scripts'), NULL, false, 'tool'),
			new MenuItem('telegram_setup.php' . $ccc, 'Telegram', get_label('The bot of the site that sends the notifications to Telegram'), NULL, false, 'send'),
			new MenuItem('log.php' . $ccc, get_label('Log'), get_label('Log'), NULL, false, 'log'),
		);
	}
	// The heading of a club, an event, a tournament, a series, a league, a player or an address on
	// the band: where it is on the site, its picture and name, a line of facts about it, what can
	// be done with it, and its tabs. $h is an EntityHeader.
	protected function show_entity_header($h, $menu)
	{
		echo '<div class="eh-top"><nav class="crumbs" aria-label="' . get_label('Breadcrumb') . '">';
		if (!empty($h->section))
		{
			echo '<a href="' . $h->section_url . '">' . $h->section . '</a>' . PageBase::icon('chev-r');
		}
		// The name of the page after the name of the entity - unless this is its main page, the
		// first of its tabs, where the name says it all.
		$main_page = count($menu) > 0 ? basename(parse_url($menu[0]->page, PHP_URL_PATH)) : '';
		if (!empty($this->_title) && $this->_title != $h->name && $main_page != '' && $main_page != basename($_SERVER['SCRIPT_NAME']))
		{
			echo '<a href="' . $menu[0]->page . '">' . $h->name . '</a>' . PageBase::icon('chev-r') . '<span aria-current="page">' . $this->_title . '</span>';
		}
		else
		{
			echo '<span aria-current="page">' . $h->name . '</span>';
		}
		echo '</nav>';
		show_back_button();
		echo '</div>';

		echo '<header class="eh' . ($h->off ? ' is-off' : '') . '">';
		echo '<div class="eh-art' . ($h->round ? ' round' : '') . ($h->cover ? ' cover' : '') . '">' . $h->art . '</div>';
		echo '<div class="eh-main"><h1>' . $h->name . '</h1>';
		if (!empty($h->sub))
		{
			echo '<p class="eh-sub">' . $h->sub . '</p>';
		}
		echo '</div>';

		// What can be done with the entity - its buttons (edit, delete...) and the pages it is managed
		// on, the tab "Management" of old - is one menu "≡" beside the name rather than a row of icons
		// and a tab. See manage_menu().
		$manage = array();
		$tabs = array();
		foreach ($menu as $item)
		{
			if (!is_null($item->submenu) && $item->text == get_label('Management'))
			{
				$manage = $item->submenu;
			}
			else
			{
				$tabs[] = $item;
			}
		}
		$menu = $tabs;
		$actions = $this->create_action() . PageBase::manage_menu($h->actions, $manage, $h->prep);
		if (!empty($h->side) || !empty($actions))
		{
			echo '<div class="eh-side">' . $h->side;
			if (!empty($actions))
			{
				echo '<div class="eh-actions">' . $actions . '</div>';
			}
			echo '</div>';
		}
		if (count($h->facts) > 0)
		{
			echo '<dl class="eh-facts">';
			foreach ($h->facts as $fact)
			{
				echo '<div><dt>' . PageBase::icon($fact[0]) . '</dt><dd>' . $fact[1] . '</dd></div>';
			}
			echo '</dl>';
		}
		echo '</header>';

		if (count($menu) > 0)
		{
			PageBase::show_menu($menu);
		}
	}

	// virtual section these functions should be overriden
	protected function prepare()
	{
	}
	
	protected function standard_title()
	{
		// The titles are written as sentences - "Ratings." - for the title of the window; a heading
		// on the band goes without the full stop. Only a single one goes: "..." stays.
		$title = $this->_title;
		if (substr($title, -1) == '.' && substr($title, -2) != '..')
		{
			$title = substr($title, 0, -1);
		}
		return '<h1>' . $title . '</h1>';
	}
	
	protected function show_title()
	{
		echo '<div class="page-hd"><div>' . $this->standard_title() . '</div><div class="page-hd-side">';
		echo '<div class="page-hd-acts">' . PageBase::manage_menu('', PageBase::get_admin_menu()) . '</div>';
		show_back_button();
		echo '</div></div>';
	}
	
	protected function show_body()
	{
	}
	
	// Sends a file instead of the page and returns true - or returns false, and the page is shown.
	// What a page that has a file to give overrides: see include/csv.php. It is called after
	// prepare(), and nothing has been written yet, so it is free to send its own headers.
	protected function send_file()
	{
		return false;
	}
	
	// A guest stopped by a page that wants a signed-in user is offered the login, and after it the page
	// opens again (loginDialog() reloads it). Who is signed in and still may not see the page is only told so.
	protected function error($exc)
	{
		global $_profile;

		if ($exc instanceof LoginExc && $_profile == NULL)
		{
			$this->_login_prompt = true;
			$this->setUserPrompt(get_label('Please sign in to see this page.'), PROMPT_TYPE_NONE);
			return;
		}
		$this->errorMessage(str_replace('"', '\\"', $exc->getMessage()));
	}
	
	protected function setUserPrompt($message, $prompt_type = PROMPT_TYPE_INFO)
	{
		$this->_prompt = $message;
		$this->_prompt_type = $prompt_type;
	}
	
	protected function getUserPrompt($prompt_type = PROMPT_TYPE_NONE)
	{
		if ($prompt_type == PROMPT_TYPE_NONE || $this->_prompt_type == $prompt_type)
		{
			return $this->_prompt;
		}
		return null;
	}
	
	protected function hasUserPrompt($prompt_type = PROMPT_TYPE_NONE)
	{
		if ($prompt_type == PROMPT_TYPE_NONE || $this->_prompt_type == $prompt_type)
		{
			return !empty($this->_prompt);
		}
		return false;
	}
	
	protected function errorMessage($message)
	{
		$this->setUserPrompt($message, PROMPT_TYPE_ERROR);
	}
	
	protected function hasError()
	{
		return $this->hasUserPrompt(PROMPT_TYPE_ERROR);
	}
	
	protected function getErrorMessage()
	{
		return $this->getUserPrompt(PROMPT_TYPE_ERROR);
	}
	
	private function _js()
	{
		global $_profile, $_lang;
	
		echo "\n<script>\n";
		// For loginDialog() in js/src/common.js: the same Google button as in the header.
		echo 'var oauthButtons = ' . json_encode(oauth_buttons_html(), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ";\n";
		// For siteIcon() in js/src/common.js: the line icons the scripts draw buttons with, from the one
		// place the site keeps them.
		$icons = array();
		foreach (array('plus', 'trash', 'edit', 'close', 'globe', 'up', 'down', 'fx', 'chev-l', 'chev-r') as $name)
		{
			$icons[$name] = PageBase::icon($name);
		}
		echo 'var siteIcons = ' . json_encode($icons, JSON_HEX_TAG) . ";\n";
?>
		var currentMenu = null;
		var setCurrentMenu = function(menu)
		{
			if (currentMenu != null)
			{
				$(currentMenu).hide();
			}
			currentMenu = menu;
		}
		
		var showLangMenu = function()
		{
			console.log(1);
			setCurrentMenu('#header-lang-menu');
			var langMenu = $('#header-lang-menu').menu();
			langMenu.show(0, function()
			{
				langMenu.position(
				{
					my: "right top",
					at: "right bottom",
					of: $('#header-lang')
				});
				$(document).one("click", function() { setCurrentMenu(null); });
			});
		}
			
<?php		
		if ($_profile != NULL)
		{
?>
			var showUserMenu = function()
			{
				setCurrentMenu('#header-user-menu');
				var userMenu = $('#header-user-menu').menu();
				userMenu.show(0, function()
				{
					userMenu.position(
					{
						my: "right top",
						at: "right bottom",
						of: $('#header-user')
					});
					$(document).one("click", function() { setCurrentMenu(null); });
				});
			}
<?php
			if (count($_profile->clubs) > 1)
			{
?>
				var showClubMenu = function()
				{
					setCurrentMenu('#header-club-menu');
					var clubMenu = $('#header-club-menu').menu();
					clubMenu.show(0, function()
					{
						clubMenu.position(
						{
							my: "right top",
							at: "right bottom",
							of: $('#header-club')
						});
						$(document).one("click", function() { setCurrentMenu(null); });
					});
				}
<?php
			}
		}
		echo "\n\t$(function()";
		echo "\n\t{\n";
		if ($this->_login > 0 && ($_profile == NULL || ($_profile->user_id != $this->_login && strtolower($_profile->user_name) != strtolower($this->_login))))
		{
			$login_name = '';
			if (is_string($this->_login))
			{
				$login_name = $this->_login;
			}
			else
			{
				$query = new DbQuery('SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $this->_login);
				if ($row = $query->next())
				{
					list ($login_name) = $row;
				}
			}
			echo "\n\t\tloginDialog(\"" . $this->_prompt . '", "' . $login_name . '");';
		}
		else if ($this->_login_prompt)
		{
			echo "\n\t\tloginDialog(\"" . $this->_prompt . '");';
		}
		switch ($this->_prompt_type)
		{
		case PROMPT_TYPE_INFO:
			echo "\n\t\tdlg.info(\"" . $this->_prompt . "\");";
			break;
		case PROMPT_TYPE_ERROR: 
			echo "\n\t\tdlg.error(\"" . $this->_prompt . "\");";
			break;
		case PROMPT_TYPE_WARNING: 
			echo "\n\t\tdlg.warning(\"" . $this->_prompt . "\");";
			break;
		}
		// Back from Google with an email that several accounts have, or none: which one to log in to,
		// or a new one - asked once, on the page the person logged in from. Closing the dialog leaves them logged out.
		if ($_profile == NULL)
		{
			$identity = oauth_get_identity();
			if (!is_null($identity) && !empty($identity->ask))
			{
				$identity->ask = false;
				echo "\n\t\tdlg.form(\"form/oauth_account.php\", function() { window.location.reload(); }, 640);";
			}
		}
		echo "\n\t\tshowMenuBar();\n\n";
		if ($_profile != NULL && ($_profile->user_flags & USER_FLAG_NO_PASSWORD) != 0)
		{
			echo "\n\t\tmr.initProfile();\n\n";
		}
		else if ($_profile != NULL && !empty($_SESSION['offer_telegram']))
		{
			// Signed up with Google, with the notifications in Telegram asked for (oauth_create in
			// api/ops/account.php): the Telegram is linked here, once.
			unset($_SESSION['offer_telegram']);
			echo "\n\t\tdlg.form(\"form/telegram_link.php\", refr, 520);\n\n";
		}
		$this->js_on_load();
		echo "\n\t});\n";
		if (is_null($this->_prompt))
		{
			$this->js();
		}
		echo "\n</script>";
	}
	
	protected function js_on_load()
	{
	}

	// How many notifications the bell in the header counts: those not read yet. notifications.php does
	// not count the ones it shows - they are read, by its script.
	protected function bell_unread()
	{
		global $_profile;
		return unread_notifications_count($_profile->user_id);
	}
	
	protected function js()
	{
	}
	
	protected function add_headers()
	{
	}
}

class MenuItem
{
	public $page;
	public $title;
	public $text;
	public $submenu;
	public $new_window;
	// What a menu "≡" shows before the words (see PageBase::manage_menu()): the name of a line icon
	// of PageBase::icon(), or a picture as 'images/imafia.png'. The tabs and the menu of the site
	// show none.
	public $icon;
	
	function __construct($page, $text, $title, $submenu = NULL, $new_window = false, $icon = NULL)
	{
		$this->page = $page;
		$this->title = $title;
		$this->text = $text;
		$this->submenu = $submenu;
		$this->new_window = $new_window;
		$this->icon = $icon;
	}
}

// What PageBase::show_entity_header() draws. Everything that is html is printed as it is.
class EntityHeader
{
	public $section;          // the part of the site the entity is listed in, for the crumbs
	public $section_url;
	public $name;
	public $art = '';         // the picture
	public $round = false;    // a person's picture is round
	public $cover = false;    // the art is a cover (card_cover()), wider than a logo
	public $sub = '';         // a line under the name: where it is up to, its stars
	public $facts = array();  // array(icon, html) each, see fact()
	public $side = '';        // to the right of the name: a rating, a button to apply
	public $actions = '';     // the icon buttons of the managers
	public $prep = NULL;      // a MenuItem: the page it is prepared or managed on, first in its menu "≡"
	public $off = false;      // closed or canceled

	function __construct($name, $section, $section_url)
	{
		$this->name = $name;
		$this->section = $section;
		$this->section_url = $section_url;
	}

	function fact($icon, $html)
	{
		if (!is_null($html) && $html !== '')
		{
			$this->facts[] = array($icon, $html);
		}
	}
}

// "City, Country" with each of them leading to its page (include/place.php).
function place_links($city_id, $city_name, $country_id, $country_name)
{
	return '<span><a href="place_main.php?bck=1&city=' . (int)$city_id . '">' . $city_name . '</a>, <a href="place_main.php?bck=1&country=' . (int)$country_id . '">' . $country_name . '</a></span>';
}

/* template

class Page extends PageBase
{
	protected function prepare()
	{
		global $_profile;
	}
	
	protected function show_body()
	{
		global $_profile;
	}
}

$page = new Page();
$page->run(get_label(''));

*/

?>