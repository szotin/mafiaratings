<?php

require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/localization.php';
// Profile::update_clubs() puts the rules of every club through upgrade_rules_code().
require_once __DIR__ . '/rules.php';

define('REQUEST_PROFILING', 0); // 0 - no profiling; 1 - profile stats to database; 2 - write every request to log file

if (REQUEST_PROFILING == 2)
{
	require_once __DIR__ . '/filelog.php';
}

$_session_state = SESSION_NO_USER;
$_agent = AGENT_BROWSER;
$_http_agent = '';
if (isset($_SERVER['HTTP_USER_AGENT']))
{
	$_http_agent = $_SERVER['HTTP_USER_AGENT'];
}

if (is_web() && !isset($_SERVER['HTTPS']) && is_production_server())
{
	$url = 'https://';
	if (isset($_SERVER['SERVER_NAME']))
	{
		$url .= $_SERVER['SERVER_NAME'];
		if ($_SERVER['SERVER_PORT'] != "80")
		{
			$url .= ':' . $_SERVER["SERVER_PORT"];
		}
	}
	else
	{
		$url .= PRODUCT_SITE;
	}
	$url .= $_SERVER['REQUEST_URI'];
	header('location: ' . $url);
}

class ProfileClub
{
	public $id;
	public $name;
	public $flags;
	public $club_flags;
	public $club_icon;
	public $langs;
	public $city_id;
	public $city;
	public $country_id;
	public $country;
	public $timezone;
	public $rules_code;
	public $scoring_id;
	public $normalizer_id;
	public $fee;
	public $currency_id;
	public $parent_id;
}

class Profile
{
	// What a profile holds. A profile lives in the session, and a session lives for ninety days,
	// so a change to what a profile holds outlives the release that made it: the profiles already
	// in a session were written by the site as it was and know nothing of the new field. Raise this
	// whenever a field is added, and every one of them is read out of the database again instead of
	// being believed. The picture of a player is what made it necessary - the icon moved out of the
	// flags into a column of its own, and the header of everybody already signed in drew the
	// picture of nobody. Raise it for a field that was being written wrongly as well: the sessions
	// that hold the wrong value are no better off than the ones that hold no value at all. The name
	// is why it is 2 - the questions a new account is asked wiped it out of the profile, and the
	// header drew the initials of nothing.
	const VERSION = 2;

	public $version;
	public $user_id;
	public $user_name;
	public $user_langs;
	public $user_email;
	public $user_phone;
	public $user_flags;
	public $user_icon;
	public $user_club_id;
	public $city_id;
	public $region_id;
	public $country_id;
	public $timezone;
	public $clubs;
	public $user_last_active;
	public $user_accounts_count;
	// The request the account was given by to the one signed in - an account without an email that a player
	// asked for (include/account_claim.php); NULL for any other. A manager or an administrator may cancel it
	// whenever they like, and then whoever is in the account must be out of it - so while this is set, every
	// request asks whether it has been canceled (see initiate_session()). Not a reason to raise VERSION: a
	// profile written before it is NULL here, and no account had been given by a request then.
	public $claim_id;

	function __construct($user_id)
	{
		global $_lang;
		list(
			$this->user_id, $this->user_name, $this->user_langs, $_lang,
			$this->user_email, $this->user_phone, $this->user_flags, $this->user_icon, $this->user_club_id,
			$this->city_id, $this->region_id, $this->country_id, $this->timezone) = 
				Db::record(
					get_label('user'), 
					'SELECT u.id, nu.name, u.languages, u.def_lang, u.email, u.phone, u.flags, u.icon, u.club_id, c.id, c.area_id, c.country_id, c.timezone FROM users u' .
						' JOIN cities c ON u.city_id = c.id' .
						' JOIN names nu ON nu.id = u.name_id AND (nu.langs & u.def_lang) <> 0'.
						' WHERE u.id = ?', $user_id);
		$this->user_id = (int)$this->user_id;
		$this->user_langs = (int)$this->user_langs;
		$_lang = (int)$_lang;
		$this->user_flags = (int)$this->user_flags;
		if (!is_null($this->user_icon))
		{
			$this->user_icon = (int)$this->user_icon;
		}
		if (!is_null($this->user_club_id))
		{
			$this->user_club_id = (int)$this->user_club_id;
		}
		$this->city_id = (int)$this->city_id;
		$this->country_id = (int)$this->country_id;
		if (is_null($this->region_id))
		{
			$this->region_id = $this->city_id;
		}
		
		list($this->user_accounts_count) = Db::record(get_label('user'), 'SELECT count(*) FROM users WHERE email = ?', $this->user_email);
		$this->user_accounts_count = (int)$this->user_accounts_count;

		$this->read_claim();
		$this->version = self::VERSION;
		$this->update_clubs();
		$this->user_last_active = time();
		$this->new_event = NULL;
	}

	// See $claim_id.
	function read_claim()
	{
		$this->claim_id = NULL;
		$query = new DbQuery('SELECT id FROM account_claims WHERE user_id = ? AND confirm_time IS NOT NULL AND cancel_time IS NULL ORDER BY id DESC LIMIT 1', $this->user_id);
		if ($row = $query->next())
		{
			$this->claim_id = (int)$row[0];
		}
	}

	// Whether the account was given by a request that has been canceled since - see $claim_id.
	function is_claim_canceled()
	{
		if (empty($this->claim_id))
		{
			return false;
		}
		$query = new DbQuery('SELECT cancel_time FROM account_claims WHERE id = ?', $this->claim_id);
		$row = $query->next();
		return !$row || !is_null($row[0]);
	}
	
	function update()
	{
		global $_lang;
		list(
			$this->user_id, $this->user_name, $this->user_langs, $_lang,
			$this->user_email, $this->user_phone, $this->user_flags, $this->user_icon, $this->user_club_id,
			$this->city_id, $this->country_id, $this->timezone) = 
				Db::record(
					get_label('user'), 
					'SELECT u.id, nu.name, u.languages, u.def_lang, u.email, u.phone, u.flags, u.icon, u.club_id, c.id, c.country_id, c.timezone FROM users u' .
						' JOIN cities c ON u.city_id = c.id' .
						' JOIN names nu ON nu.id = u.name_id AND (nu.langs & u.def_lang) <> 0'.
						' WHERE u.id = ?',
					$this->user_id);
		$this->user_id = (int)$this->user_id;
		$this->user_langs = (int)$this->user_langs;
		$_lang = (int)$_lang;
		$this->user_flags = (int)$this->user_flags;
		if (!is_null($this->user_icon))
		{
			$this->user_icon = (int)$this->user_icon;
		}
		if (!is_null($this->user_club_id))
		{
			$this->user_club_id = (int)$this->user_club_id;
		}
		$this->city_id = (int)$this->city_id;
		$this->country_id = (int)$this->country_id;

		$this->read_claim();
		$this->version = self::VERSION;
		$this->update_clubs();
		$this->user_last_active = time();
		$this->new_event = NULL;
	}
	
	function update_clubs()
	{
		global $_lang;
	
		$this->clubs = array();
		$sep = '';
		if ($this->is_admin())
		{
			$query = new DbQuery(
				'SELECT c.id, nc.name, ' . (USER_PERM_PLAYER | USER_PERM_REFEREE | USER_PERM_MANAGER) . ', c.flags, c.icon, c.langs, i.id, ni.name, i.country_id, no.name, i.timezone, c.rules, c.scoring_id, c.normalizer_id, c.fee, c.currency_id, c.parent_id FROM clubs c' .
					' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' JOIN cities i ON c.city_id = i.id ' .
					' JOIN names ni ON i.name_id = ni.id AND (ni.langs & '.$_lang.') <> 0' .
					' JOIN countries o ON i.country_id = o.id ' .
					' JOIN names no ON o.name_id = no.id AND (no.langs & '.$_lang.') <> 0' .
					' ORDER BY nc.name');
		}
		else
		{
			$query = new DbQuery(
				'SELECT c.id, nc.name, uc.flags, c.flags, c.icon, c.langs, i.id, ni.name, i.country_id, no.name, i.timezone, c.rules, c.scoring_id, c.normalizer_id, c.fee, c.currency_id, c.parent_id FROM club_regs uc' .
					' JOIN clubs c ON c.id = uc.club_id' .
					' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' JOIN cities i ON i.id = c.city_id' .
					' JOIN names ni ON i.name_id = ni.id AND (ni.langs & '.$_lang.') <> 0' .
					' JOIN countries o ON i.country_id = o.id ' .
					' JOIN names no ON o.name_id = no.id AND (no.langs & '.$_lang.') <> 0' .
					' WHERE uc.user_id = ?' .
					' ORDER BY nc.name', $this->user_id);
		}
		if ($query)
		{
			while ($row = $query->next())
			{
				$pc = new ProfileClub();
				list($pc->id, $pc->name, $pc->flags, $pc->club_flags, $pc->club_icon, $pc->langs, $pc->city_id, $pc->city, $pc->country_id, $pc->country, $pc->timezone, $pc->rules_code, $pc->scoring_id, $pc->normalizer_id, $pc->fee, $pc->currency_id, $pc->parent_id) = $row;
				$pc->id = (int)$pc->id;
				$pc->flags = (int)$pc->flags;
				$pc->club_flags = (int)$pc->club_flags;
				$pc->langs = (int)$pc->langs;
				$pc->city_id = (int)$pc->city_id;
				$pc->country_id = (int)$pc->country_id;
				$pc->scoring_id = (int)$pc->scoring_id;
				$pc->normalizer_id = is_null($pc->normalizer_id) ? null : (int)$pc->normalizer_id;
				$pc->currency_id = (int)$pc->currency_id;
				$pc->parent_id = is_null($pc->parent_id) ? null : (int)$pc->parent_id;
				$pc->rules_code = upgrade_rules_code($pc->rules_code);
				$this->clubs[$pc->id] = $pc;
			}
		}
	}
	
	function is_admin()
	{
		return ($this->user_flags & USER_PERM_ADMIN) != 0;
	}
	
	function has_club_perm($perm, $club_id)
	{
		return isset($this->clubs[$club_id]) && ($this->clubs[$club_id]->flags & $perm) != 0;
	}
	
	function is_club_referee($club_id)
	{
		return $this->has_club_perm(USER_PERM_REFEREE, $club_id);
	}
	
	function is_club_manager($club_id)
	{
		return $this->has_club_perm(USER_PERM_MANAGER, $club_id);
	}
	
	function is_club_player($club_id)
	{
		return $this->has_club_perm(USER_PERM_PLAYER, $club_id);
	}
	
	function get_clubs_count($permission = 0)
	{
		if ($permission == 0)
		{
			return count($this->clubs);
		}
		$count = 0;
		foreach ($this->clubs as $club)
		{
			if (($club->flags & $permission) != 0)
			{
				++$count;
			}
		}
		return $count;
	}
	
	function get_comma_sep_clubs($permission = 0)
	{
		$csc = '';
		$sep = '';
		$count = 0;
		foreach ($this->clubs as $club)
		{
			if ($permission == 0 || ($club->flags & $permission) != 0)
			{
				$csc .= $sep . $club->id;
				$sep = ', ';
			}
		}
		if ($sep == '')
		{
			return -1;
		}
		return $csc;
	}
	
	// One row of league_managers per user and league, carrying the permissions they have in it
	// the way club_regs and series_regs do - USER_PERM_MANAGER, USER_PERM_REFEREE.
	function has_league_perm($perm, $league_id)
	{
		if ($this->is_admin())
		{
			return true;
		}
		
		if (!is_numeric($league_id) || $league_id <= 0)
		{
			return false;
		}
		
		list ($count) = Db::record(get_label('league'),
			'SELECT count(*) FROM league_managers WHERE league_id = ? AND user_id = ? AND (flags & ?) <> 0',
			$league_id, $this->user_id, $perm);
		return $count > 0;
	}
	
	function is_league_manager($league_id)
	{
		return $this->has_league_perm(USER_PERM_MANAGER, $league_id);
	}
	
	// A referee in every tournament played in any series of the league - see
	// is_tournament_series_referee().
	function is_league_referee($league_id)
	{
		return $this->has_league_perm(USER_PERM_REFEREE, $league_id);
	}
	
	function is_event_player($event_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($event_id) && $event_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM event_regs WHERE event_id = ? AND user_id = ?', $event_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_PLAYER) != 0;
			}
		}
		return false;
	}
	
	function is_event_regeree($event_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($event_id) && $event_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM event_regs WHERE event_id = ? AND user_id = ?', $event_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_REFEREE) != 0;
			}
		}
		return false;
	}
	
	function is_event_manager($event_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($event_id) && $event_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM event_regs WHERE event_id = ? AND user_id = ?', $event_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_MANAGER) != 0;
			}
		}
		return false;
	}
	
	function is_tournament_player($tournament_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($tournament_id) && $tournament_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM tournament_regs WHERE tournament_id = ? AND user_id = ?', $tournament_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_PLAYER) != 0;
			}
		}
		return false;
	}
	
	function is_tournament_regeree($tournament_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($tournament_id) && $tournament_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM tournament_regs WHERE tournament_id = ? AND user_id = ?', $tournament_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_REFEREE) != 0;
			}
		}
		return false;
	}
	
	function is_tournament_manager($tournament_id)
	{
		if ($this->is_admin())
		{
			return true;
		}

		if (is_numeric($tournament_id) && $tournament_id > 0)
		{
			$query = new DbQuery('SELECT flags FROM tournament_regs WHERE tournament_id = ? AND user_id = ?', $tournament_id, $this->user_id);
			if ($row = $query->next())
			{
				list($flags) = $row;
				return ($flags & USER_PERM_MANAGER) != 0;
			}
		}
		return false;
	}
}

// Where the site is served from, so that a cookie set anywhere in it is sent back from everywhere
// in it.
//
// setcookie() with no path gives the cookie the directory of the script that set it. Logging in
// happens in api/ops/account.php, so auth_key was scoped to /api/ops and the browser never sent it
// to a page. The session cookie has path=/ from php.ini and did reach every page, which is why the
// login held while the session file lived and vanished with it.
function get_cookie_path()
{
	$path = rtrim((string)parse_url(get_server_url(false), PHP_URL_PATH), '/');
	return $path == '' ? '/' : $path;
}

// How long the cookie is good for. A year rather than something wilder: browsers cap what they
// will keep anyway (Chrome at 400 days), and time() plus a decade overflows a 32 bit build before
// long. What actually makes it endless is that every request pushes the expiry back out again.
define('AUTH_KEY_LIFETIME', 60 * 60 * 24 * 365);

function set_auth_key_cookie($auth_key, $expire)
{
	$path = get_cookie_path();

	// secure follows the scheme the request actually arrived on rather than being switched on
	// flatly. Production answers http with a redirect to https, so a real page there is always
	// https and the cookie is always marked; the testing server is plain http, where marking it
	// would stop the browser sending it back at all.
	$secure = get_server_protocol() == 'https';

	// httponly: nothing in the site's javascript reads this cookie, and it is the one thing an
	// attacker would want out of the page.
	setcookie('auth_key', $auth_key, $expire, $path, '', $secure, true);

	// Browsers still hold the copies written before this had a path, scoped to whatever directory
	// set them - api/ops for a login. They would be sent alongside the right one, so they are
	// cleared from here, which is the only place that can name their path.
	$script_dir = rtrim(str_replace('\\', '/', dirname(get_page_name())), '/');
	if ($script_dir != '' && $script_dir != $path)
	{
		setcookie('auth_key', '', time() - 3600, $script_dir, '', $secure, true);
	}
}

// $remember: 0 - do not remember; >0 - remember; <0 - leave as is
function remember_user($remember = 1)
{
	global $_profile;
	
	if ($remember < 0)
	{
		list($auth_key) = Db::record(get_label('user'), 'SELECT auth_key FROM users WHERE id = ?', $_profile->user_id);
		if ($auth_key == '')
		{
			$remember = 1;
		}
	}
	
	if ($remember == 0)
	{
		$auth_key = '';
		set_auth_key_cookie($auth_key, time() - 3600);
	}
	else
	{
		// Generate new auth key for each log in (so old auth key can not be used multiple times in case 
		// of cookie hijacking)
		$auth_key = md5(rand_string(10) . $_profile->user_name . 'mafia');
		set_auth_key_cookie($auth_key, time() + AUTH_KEY_LIFETIME);
	}
	Db::exec(get_label('user'), 'UPDATE users SET auth_key = ? WHERE id = ?', $auth_key, $_profile->user_id);
}

// $remember: 0 - do not remember; >0 - remember; <0 - leave as is; NULL - the session only.
//
// NULL is for a sign-in by a link of an email (email_request.php): the key that keeps the user signed
// in is left alone. Any other way it is a new one (remember_user()), and the browsers remembered with
// the old one are signed out when their sessions end - and the daily email has some twenty links,
// opened on a phone, or by a mail gateway that opens the links of the emails it lets through. This
// browser is not remembered by it either. If it is remembered already - for this user, it has signed
// in by its key before this (initiate_session()) and stays so; for somebody else, it is not any more:
// it would be them again when the session ends.
function login($user_id, $remember = 1)
{
	global $_profile, $_lang;

	$previous_id = is_null($_profile) ? 0 : $_profile->user_id;
	$_profile = new Profile($user_id);
	if (!is_null($remember))
	{
		remember_user($remember);
	}
	else if ($previous_id != $user_id && isset($_COOKIE['auth_key']) && $_COOKIE['auth_key'] != '')
	{
		set_auth_key_cookie('', time() - 3600);
	}
	
	session_unset();
	// A new session id for the one who logged in, the old one thrown away. Throwing it away can
	// fail - on Windows the file of a session cannot be deleted while another request of the same
	// browser holds it open - and then PHP leaves the id as it was and closes the session as well: what
	// is put in $_SESSION after that is never written, and the one who logged in is not logged in. So
	// the session is opened again - it reads the old file, which is emptied again - and the id changes
	// all the same; the old file is left to the garbage collector of sessions.
	if (!@session_regenerate_id(true))
	{
		if (session_status() != PHP_SESSION_ACTIVE)
		{
			session_start();
			session_unset();
		}
		session_regenerate_id(false);
	}
	
	$_SESSION['profile'] = $_profile;
	$_SESSION['lang_code'] = get_lang_code($_lang);
	
	if (defined('REDIRECT_ON_LOGIN'))
	{
		header('location: index.php');
	}
	return true;
}

function logout()
{
	global $_profile;
	// Need to delete auth key from database so cookie can no longer be used
	set_auth_key_cookie('', time() - 3600);
	if ($_profile != NULL)
	{
		Db::exec(get_label('user'), 'UPDATE users SET auth_key = \'\' WHERE id = ?', $_profile->user_id);
	}

	$_profile = NULL;
    unset($_SESSION['profile']);
    unset($_SESSION['lang_code']);
	session_unset();
	session_destroy(); 
	$_SESSION = array();
}

function get_session_state()
{
//    echo '<pre>';
//    print_r($_POST);
//    echo '</pre>';

	if (isset($_SESSION['profile']))
	{
		// Push the expiry back out on every request, so that the cookie of somebody who keeps
		// using the site never runs out from under them. No new key and no database write - the
		// same value, dated further ahead.
		if (isset($_COOKIE['auth_key']) && $_COOKIE['auth_key'] != '')
		{
			set_auth_key_cookie($_COOKIE['auth_key'], time() + AUTH_KEY_LIFETIME);
		}

        // already logged on
        // now check if the session is expired
		// !!! I have commented this code, because session expiration is anoying.
		// !!! Let's see how it goes without it.
/*	    
		$_profile = $_SESSION['profile'];
		if (!isset($_COOKIE['auth_key']))
	    {
		    $oldtime = $_profile->user_last_active;
            $currenttime = time();
		    if (!empty($oldtime))
            {
                // this is equivalent to 30 minutes
			    if ($oldtime + 30 * 60 < $currenttime)
                { 
				    return SESSION_TIMEOUT;
			    }
		    }
		    $_profile->user_last_active = $currenttime;
	    }*/
		return SESSION_OK;
	}
 
    // Check that cookie is set
    if (isset($_COOKIE['auth_key']))
    {
        $auth_key = $_COOKIE['auth_key'];
 
        // Select user from database where auth key matches (auth keys are unique)
		$query = new DbQuery('SELECT id FROM users WHERE auth_key = ?', $auth_key);
		if ($query->num_rows($query) == 1)
		{
			list ($user_id) = $query->next();
			if (login($user_id, 1))
			{
				return SESSION_OK;
			}
		}

        // not found
        set_auth_key_cookie('', time() - 3600);
    }
    return SESSION_NO_USER;
}

// The end of a request that started a session - see initiate_session(). The session is thrown away
// unless something was put in it that the next request will ask for: whoever logged in, a token a
// login or a partner site is waiting on, the demo game. What the page keeps for its own convenience
// (the language of the browser, the trail of the back button) is worked out again next time.
function drop_empty_session()
{
	if (session_status() != PHP_SESSION_ACTIVE)
	{
		return;
	}
	foreach ($_SESSION as $key => $value)
	{
		if (!in_array($key, session_convenience_keys()))
		{
			return;
		}
	}
	session_destroy();
}

// What a page keeps in the session for its own convenience and works out again when it is gone: a
// session holding nothing else is empty. The garbage collector goes by the same list - see
// GarbageCollector.sessions.
function session_convenience_keys()
{
	return array('lang_code', 'back_tabs', 'back_list', 'last_page', 'current_function');
}

// The folder the sessions are kept in - see initiate_session().
function get_session_dir()
{
	// The sessions are kept on our own disk, in a folder beside the site rather than under
	// /var on the server: then what fills up is this account's own space, which we can look at
	// and empty over FTP, and not a partition shared with every other site on the machine.
	// __DIR__ is the include folder, one below the site, so the folder named here stands next
	// to the site and outside the web root - nothing in it is ever served. Should it turn out
	// not to be writable, the host's folder is still better than no sessions at all.
	$session_path = dirname(dirname(__DIR__)) . '/sessions';
	if (!is_dir($session_path))
	{
		@mkdir($session_path, 0700, true);
	}
	if (!is_dir($session_path))
	{
		$base_path = ini_get('session.save_path');
		if (empty($base_path))
		{
			$base_path = sys_get_temp_dir();
		}
		$session_path = rtrim($base_path, '/\\') . '/mafiaratings';
		if (!is_dir($session_path))
		{
			@mkdir($session_path, 0700);
		}
	}
	return $session_path;
}

// Whether the user agent says it is a program rather than somebody at a browser: a crawler, a headless
// browser, a script. It only has to be good enough to tell the ones that announce themselves - the
// others pass for people, and keep a session as people do.
function is_robot_agent($agent)
{
	if (empty($agent))
	{
		return true;
	}
	return preg_match('/bot|crawl|spider|slurp|lightpanda|headless|webindexer|facebookexternalhit|python|httpx|curl|wget|okhttp|go-http|java\/|scrapy|axios|node-fetch|libwww|phantomjs|puppeteer|playwright|selenium/i', $agent) == 1;
}

function initiate_session($lang_code = NULL)
{
	global $_session_state, $_profile, $_agent, $_lang;
	global $_default_date_translations, $_http_agent, $labelMenu;

	$session_timeout = 60 * 60 * 24 * 90; // 90 days
	ini_set('session.gc_maxlifetime', $session_timeout);
	ini_set('session.cookie_lifetime', $session_timeout);
	// Somebody has to delete a session file in the end. These were kept for ninety days with
	// the collector switched off, and written into a subdirectory of the host's own session
	// folder, which the host's own cleaner does not go down into - so nothing deleted them at
	// all. The folder filled the partition it sits on, and session_start() started answering
	// "No space left on device" to people trying to log in. One load in a thousand now sweeps
	// the folder and takes out what has not been touched in the ninety days a session is kept
	// for, which leaves everybody still using the site where they were.
	ini_set('session.gc_probability', 1);
	ini_set('session.gc_divisor', 1000);

	session_save_path(get_session_dir());

	// Whether the visitor came with a session, asked before session_start() gives them one.
	$session_is_new = !isset($_COOKIE[session_name()]);
    session_start();
	if ($session_is_new || is_robot_agent($_http_agent))
	{
		// A robot that keeps its cookies is no better: the headless browsers the AI agents use load a
		// page with no cookie, and the scripts of the page then ask the site again with the cookie they
		// were given - a session kept for every page they look at, two hundred thousand a day. Those
		// that say what they are lose their sessions every time, the cookie or no cookie.
		//
		// A request that brought no session cookie is, nearly always, something that will never bring
		// one: a crawler, a monitor, a script asking the API. Each of them was left a session file for
		// ninety days - millions of files in the end, a folder too full to take another one
		// ("No space left on device") and too long for the collector to get through in the sixty
		// seconds a request has. So a session that was started by this request and has nothing in it
		// worth coming back for is not kept: a browser sends the cookie it was given with its next
		// request, and gets its session then.
		register_shutdown_function('drop_empty_session');
	}
	// localization
	if (is_valid_lang_code($lang_code))
	{
		// The language is requested for this page only. It does not change the language of the session.
		$_lang = get_lang_by_code($lang_code);
	}
	else if (isset($_SESSION['lang_code']))
	{
		$lang_code = $_SESSION['lang_code'];
		$_lang = get_lang_by_code($lang_code);
	}
	else
	{
		$_lang = get_browser_lang();
		$lang_code = $_SESSION['lang_code'] = get_lang_code($_lang);
	}
	
	if (!is_valid_lang_code($lang_code))
	{
		$_lang = LANG_ENGLISH;
		$lang_code = $_SESSION['lang_code'] = get_lang_code(LANG_ENGLISH);
	}

	$_session_state = get_session_state();
	$_profile = NULL;
	if (isset($_SESSION['profile']))
	{
		$_profile = $_SESSION['profile'];
		// A profile written by the site as it was before the last change to what a profile holds is
		// read out of the database again rather than believed - see Profile::VERSION.
		if (!isset($_profile->version) || $_profile->version !== Profile::VERSION)
		{
			// A session of an account that has been deleted since (merged into another one, say): the refresh
			// would not find the user, and every page of that session died with "Unable to find user"
			// until the session expired (eight times in a few minutes on December 9, 2026). It goes on
			// without anybody in it, as a canceled claim below.
			list($user_exists) = Db::record(get_label('user'), 'SELECT count(*) FROM users WHERE id = ?', $_profile->user_id);
			if ($user_exists == 0)
			{
				set_auth_key_cookie('', time() - 3600);
				unset($_SESSION['profile']);
				$_profile = NULL;
			}
			else
			{
				// The refresh reads the player's own language out of the database, and names the clubs in
				// it. The language of this request has already been decided and stays as it is.
				$lang = $_lang;
				$_profile->update();
				$_lang = $lang;
				$_profile->update_clubs();
				$_SESSION['profile'] = $_profile;
			}
		}
		// Whoever got this account by asking for it is out of it once the request is canceled - see
		// Profile::$claim_id. Not logout(): the session goes on, without anybody in it; the key that
		// kept them signed in is gone from the account already (account_claim_cancel()).
		if (!is_null($_profile) && $_profile->is_claim_canceled())
		{
			set_auth_key_cookie('', time() - 3600);
			unset($_SESSION['profile']);
			$_profile = NULL;
		}
	}

	if (isset($_REQUEST['bck']))
	{
		$back_value = $_REQUEST['bck'];
		$tab = &get_back_tab();
		if ($back_value == 0)
		{
			$tab['list'] = array();
		}
		else if (!is_null($tab['last']))
		{
			$tab['list'][] = $tab['last'];
		}
		unset($tab);

		$uri = get_page_url();
		$back_beg = strpos($uri, '&bck=');
		if ($back_beg === false)
		{
			$back_beg = strpos($uri, '?bck=');
		}
		if ($back_beg !== false)
		{
			$back_end = strpos($uri, '&', $back_beg + 5);
			if ($back_end !== false)
			{
				$uri = substr($uri, 0, $back_beg + 1) . substr($uri, $back_end + 1);
			}
			else
			{
				$uri = substr($uri, 0, $back_beg);
			}
		}
		header('location: ' . $uri);
	}

	require_once __DIR__ . '/languages/' . $lang_code . '/labels.php';
	$_default_date_translations = include(__DIR__ . '/languages/' . $lang_code . '/date.php');

	if (stripos($_http_agent,"iPod"))
	{
		$_agent = AGENT_IPOD;
	}
	else if(stripos($_http_agent,"iPhone"))
	{
		$_agent = AGENT_IPHONE;
	}
	else if(stripos($_http_agent,"iPad"))
	{
		$_agent = AGENT_IPAD;
	}
	else if(stripos($_http_agent,"Android"))
	{
		$_agent = AGENT_ANDROID;
	}
	else if(stripos($_http_agent,"webOS"))
	{
		$_agent = AGENT_WEBOS;
	}

	/*echo '<pre>';
	print_r($_SESSION);
	echo '</pre>';*/
}

function parse_request_params($params)
{
	$array = array();
	$pos = 0;
	do
	{
		$next = strpos($params, '&', $pos);
		if ($next === false)
		{
			$pair = substr($params, $pos);
		}
		else
		{
			$pair = substr($params, $pos, $next - $pos);
			++$next;
		}
		
		$eq_pos = strpos($pair, '=');
		if ($eq_pos === false)
		{
			$array[$pair] = '';
		}
		else
		{
			$array[substr($pair, 0, $eq_pos)] = substr($pair, $eq_pos + 1);
		}
		$pos = $next;
		
	} while ($pos !== false);
	
	return $array;
}

function add_request_params($request, $params)
{
	$pos = strpos($request, '?');
	if ($pos === false)
	{
		return $request . '?' . $params;
	}
	
	++$pos;
	$row = substr($request, 0, $pos);
	$array1 = parse_request_params(substr($request, $pos));
	$array2 = parse_request_params($params);
	
	foreach ($array2 as $key => $value)
	{
		$array1[$key] = $value;
	}
	
	$sep = '';
	foreach ($array1 as $key => $value)
	{
		$row .= $sep . $key . '=' . $value;
		$sep = '&';
	}
	return $row;
}

// The way back is kept for every browser tab on its own. It used to be one list for the whole
// session, and a person with the site open in two tabs had each of them writing its pages over
// the other's: Back in one tab led to a page seen in the other.
//
// Now the session holds a list per tab, under an id the tab is given on its first page. The
// page knows its id (PageBase::show_header() writes it into the page) and hands it to the
// server in the mr_tab cookie at the moment it is left - in beforeunload, which comes before
// the request for the next page goes out - and takes the cookie away again as soon as the next
// page is shown. So a request with the cookie is a tab going on to its next page, and a request
// without one is a tab that has just been opened: by a link opened in a new tab, a bookmark, an
// address typed in. A new tab starts as a copy of the tab it was opened from, found by the page
// it was opened from (the Referer), which is that tab's last page; so bck=1 in a link opened in
// a new tab still leads back to where the link was. Opened from nowhere, it starts empty.
//
// The server answers with the cookie too, so that a redirect - bck=1 is always followed by one -
// stays in the tab it started in even when that tab is a new one.
define('BACK_TAB_COOKIE', 'mr_tab');
define('BACK_TABS_MAX', 16);

$_back_tab_id = NULL;

function _find_back_tab_by_referer($tabs)
{
	if (!isset($_SERVER['HTTP_REFERER']))
	{
		return NULL;
	}
	$referer = parse_url($_SERVER['HTTP_REFERER']);
	if ($referer === false || !isset($referer['path']))
	{
		return NULL;
	}
	$referer_url = $referer['path'];
	if (isset($referer['query']))
	{
		$referer_url .= '?' . $referer['query'];
	}

	$found = NULL;
	foreach ($tabs as $id => $tab)
	{
		if (!is_null($tab['last']) && $tab['last'][1] == $referer_url && (is_null($found) || $tab['time'] > $tabs[$found]['time']))
		{
			$found = $id;
		}
	}
	return $found;
}

function get_back_tab_id()
{
	global $_back_tab_id;

	if (!is_null($_back_tab_id))
	{
		return $_back_tab_id;
	}

	// The list the whole session used to share.
	unset($_SESSION['back_list']);
	unset($_SESSION['last_page']);

	if (!isset($_SESSION['back_tabs']) || !is_array($_SESSION['back_tabs']))
	{
		$_SESSION['back_tabs'] = array();
	}
	$tabs = &$_SESSION['back_tabs'];

	$id = NULL;
	if (isset($_COOKIE[BACK_TAB_COOKIE]))
	{
		$cookie = $_COOKIE[BACK_TAB_COOKIE];
		if (is_string($cookie) && preg_match('/^[0-9a-f]{12}$/', $cookie) && isset($tabs[$cookie]))
		{
			$id = $cookie;
		}
	}

	if (is_null($id))
	{
		$id = bin2hex(random_bytes(6));
		$source = _find_back_tab_by_referer($tabs);
		if (is_null($source))
		{
			$tabs[$id] = array('last' => NULL, 'list' => array());
		}
		else
		{
			$tabs[$id] = array('last' => $tabs[$source]['last'], 'list' => $tabs[$source]['list']);
		}

		// The tabs that were closed are never told about; the ones not used for the longest go.
		while (count($tabs) > BACK_TABS_MAX)
		{
			$oldest = NULL;
			foreach ($tabs as $tab_id => $tab)
			{
				if ($tab_id != $id && (is_null($oldest) || $tab['time'] < $tabs[$oldest]['time']))
				{
					$oldest = $tab_id;
				}
			}
			unset($tabs[$oldest]);
		}
	}
	$tabs[$id]['time'] = time();
	unset($tabs);

	if (!headers_sent())
	{
		setcookie(BACK_TAB_COOKIE, $id, 0, get_cookie_path());
	}
	$_back_tab_id = $id;
	return $id;
}

function &get_back_tab()
{
	$id = get_back_tab_id();
	// login() empties the session, and a page that logs somebody in (email_request.php, oauth_callback.php)
	// goes on with the id of a tab the session no longer has: the tab starts anew.
	if (!isset($_SESSION['back_tabs'][$id]['list']))
	{
		$_SESSION['back_tabs'][$id] = array('last' => NULL, 'list' => array());
	}
	return $_SESSION['back_tabs'][$id];
}

// The script that keeps the tab's id in the cookie exactly while the tab is going to its next page.
function show_back_tab_script()
{
	$id = get_back_tab_id();
	echo '<script>(function(){';
	echo 'var n="' . BACK_TAB_COOKIE . '",t="' . $id . '",p="' . get_cookie_path() . '";';
	echo 'function s(v){document.cookie=n+"="+v+";path="+p+(v?"":";max-age=0");}';
	echo 's("");';
	echo 'window.addEventListener("pageshow",function(){s("");});';
	// Still here a few seconds later means the page was not left after all (the leaving was cancelled,
	// or the link was a download) - and then the next request is not this tab's.
	echo 'window.addEventListener("beforeunload",function(){s(t);setTimeout(function(){s("");},5000);});';
	echo '})();</script>';
}

function _get_back_top($params)
{
	$tab = &get_back_tab();
	$current_back = count($tab['list']) - 1;
	if ($current_back < 0)
	{
		return NULL;
	}
	if ($params != NULL)
	{
		$tab['list'][$current_back][1] = add_request_params($tab['list'][$current_back][1], $params);
	}
	return $tab['list'][$current_back];
}

function get_back_page($params = NULL)
{
	$top = _get_back_top($params);
	if (is_null($top))
	{
		return '';
	}
	return $top[1];
}

function show_back_button($params = NULL)
{
	$top = _get_back_top($params);
	if (!is_null($top))
	{
		echo '<a class="back" href="' . $top[1] . '" onclick="this.blur();" title="' . get_label('Back to the [[0]]', $top[0]) . '"><span>' . get_label('Back') . '</span></a>';
	}
}

function can_go_back()
{
	$tab = &get_back_tab();
	return count($tab['list']) >= 1;
}

function redirect_back($params = NULL)
{
	$top = _get_back_top($params);
	if (!is_null($top))
	{
		throw new RedirectExc($top[1]);
	}
}

// Called by every page shown: this is now the tab's last page, the one bck=1 leads back to; and
// if the tab has just come back to the page on top of its list, it has gone back, and that page
// is taken off.
function set_back_tab_page($title, $url)
{
	$tab = &get_back_tab();
	$tab['last'] = array($title, $url);
	$last_back = count($tab['list']) - 1;
	if ($last_back >= 0 && $tab['list'][$last_back][1] == $url)
	{
		array_pop($tab['list']);
	}
}

function show_option($option_value, $current_value, $text, $title = NULL)
{
	$result = false;
	echo '<option value="' . $option_value . '"';
	if ($title != NULL)
	{
		echo ' title="' . $title . '"';
	}
	if ($option_value === $current_value)
	{
		echo ' selected';
		$result = true;
	}
	echo '>' .  $text . '</option>';
	return $result;
}

function get_timezone()
{
	global $_profile;
	if ($_profile != NULL)
	{
		return $_profile->timezone;
	}
	return 'America/Vancouver'; // Later we can do something smarter
}

function dialog_title($title)
{
	echo '<title=' . $title . '>';
}

function get_lock_path()
{
	return $_SERVER['DOCUMENT_ROOT'] . '/lock';
}

function is_site_locked()
{
	return is_dir(get_lock_path());
}

function check_maintenance()
{
	if (is_site_locked())
	{
		throw new FatalExc(get_label('[0] is under maintenance. Please repeat the request later.', PRODUCT_NAME));
	}
}

function lock_site($lock)
{
	$path = get_lock_path();
	if ($lock)
	{
		if (!is_dir($path))
		{
			mkdir($path);
		}
	}
	else if (is_dir($path))
	{
		rmdir($path);
	}
}

function is_sanctioned($country_id, $time = 1677196801)
{
	return $country_id == 2 /* Russia */ && $time >= 1677196800 /* Feb 24, 2022 */;
}

function write_profiling_info($request_duration)
{
	global $_http_agent, $_profile;
	
	switch (REQUEST_PROFILING)
	{
	case 1:
		$page = $_SERVER['PHP_SELF'];
		Db::begin();
		$query = new DbQuery('SELECT num, mean, variance, maximum FROM profiling_pages WHERE page = ?', $page);
		if ($row = $query->next())
		{
			list ($num, $mean, $variance, $max) = $row;
			$vu = new VarianceUpdater($num, $mean, $variance);
			$vu->addNumber($request_duration);
			$max = max($max, $request_duration);
			Db::exec('stats', 'UPDATE profiling_pages SET num = ?, mean = ?, variance = ?, maximum = ? WHERE page = ?', $vu->n, $vu->mean, $vu->variance, $max, $page);
		}
		else
		{
			$vu = new VarianceUpdater();
			$vu->addNumber($request_duration);
			Db::exec('stats', 'INSERT INTO profiling_pages (page, num, mean, variance, maximum) VALUES (?, ?, ?, ?, ?)', $page, $vu->n, $vu->mean, $vu->variance, $request_duration);
		}
		
		$ip = get_client_ip();
		$query = new DbQuery('SELECT num, sum FROM profiling_ips WHERE ip = ?', $ip);
		if ($row = $query->next())
		{
			list ($num, $sum) = $row;
			++$num;
			$sum += $request_duration;
			Db::exec('stats', 'UPDATE profiling_ips SET num = ?, sum = ? WHERE ip = ?', $num, $sum, $ip);
		}
		else
		{
			Db::exec('stats', 'INSERT INTO profiling_ips (ip, agent, num, sum) VALUES (?, ?, 1, ?)', $ip, $_http_agent, $request_duration);
		}
		Db::commit();
		break;
		
	case 2:
		//print_json($_SERVER);
		$user_name = '';
		if ($_profile != NULL)
		{
			$user_name = '; user: ' . $_profile->user_name;
		}
		log_to_file('URI: ' . $_SERVER['REQUEST_URI'] . $user_name . '; duration: ' . number_format($request_duration, 3) . '; IP: ' . get_client_ip() . '; agent: ' . $_http_agent);
		break;
	}
}

?>