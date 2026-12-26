<?php

require_once '../../include/api.php';
require_once '../../include/club.php';
require_once '../../include/notification.php';
require_once '../../include/city.php';
require_once '../../include/country.php';
require_once '../../include/address.php';
require_once '../../include/event.php';
require_once '../../include/url.php';
require_once '../../include/scoring.php';
require_once '../../include/names.php';

define('CURRENT_VERSION', 0);

class ApiPage extends OpsApiPageBase
{
	// The names of the club from the request: "name" for all languages and "name_xx" for a language
	// that has its own. Names checks the ones of the languages and that none of them is used by
	// another club; the one for all languages is checked here.
	private function get_names($club_id = 0)
	{
		$names = new Names(0, get_label('club name'), 'clubs', $club_id);
		if (count($names->names) > 0)
		{
			$name = trim($names->names[0]->name);
			if ($name == '')
			{
				throw new Exc(get_label('Please enter [0].', get_label('club name')));
			}
			check_name($name, get_label('club name'));
			$names->names[0]->name = $name;
		}
		return $names;
	}

	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile, $_lang;
		
		check_permissions(PERMISSION_USER);
		$names = $this->get_names();

		$parent_id = (int)get_optional_param('parent_id', 0);
		$url = get_optional_param('url');
		$phone = get_optional_param('phone');
		$city_id = (int)get_optional_param('city_id', -1);
		
		$langs = (int)get_optional_param('langs', $_profile->user_langs);
		if ($langs == 0)
		{
			throw new Exc(get_label('Please select at least one language.'));
		}
		
		$email = trim(get_optional_param('email', $_profile->user_email));
		if (!empty($email) && !is_email($email))
		{
			throw new Exc(get_label('[0] is not a valid email address.', $email));
		}
		
		$rules_code = check_rules_code(get_optional_param('rules_code', get_site_rules()));
		// The club gets its own copies of these - see own_system().
		$scoring_id = (int)get_optional_param('scoring_id', 0);
		if ($scoring_id <= 0)
		{
			$scoring_id = get_site_scoring_id();
		}
		$normalizer_id = get_site_normalizer_id();
		$gaining_id = get_site_gaining_id();
		// The system of the club: the league whose defaults the club starts from.
		$system_league_id = (int)get_optional_param('system_league_id', 0);
		
		Db::begin();
		if ($city_id <= 0)
		{
			$city_id = retrieve_city_id(get_required_param('city'), retrieve_country_id(get_required_param('country')), get_timezone());
		}
		list($city_name, $currency_id, $country_id) = Db::record(get_label('city'), 'SELECT n.name, co.currency_id, co.id FROM cities c JOIN countries co ON co.id = c.country_id JOIN names n ON n.id = c.name_id AND (n.langs & ' . LANG_ENGLISH . ') <> 0 WHERE c.id = ?', $city_id);
		if (is_sanctioned($country_id))
		{
			throw new Exc(get_label('Due to international sanctions against Russia, the creation of [0] in this country is currently unavailable.', get_label('clubs')));
		}
		
		$is_admin = is_permitted(PERMISSION_ADMIN);
		if ($parent_id > 0)
		{
			list($rules_code, $scoring_id, $normalizer_id, $gaining_id) = Db::record(get_label('club'), 'SELECT rules, scoring_id, normalizer_id, gaining_id FROM clubs WHERE id = ?', $parent_id);
			$rules_code = upgrade_rules_code($rules_code);
		}
		else
		{
			$parent_id = NULL;
		}
		// With a system the club starts from the defaults of that league: its rules - the rules above
		// put through the filter of the league - and copies of its systems. Without one a sub-club
		// starts from its parent, any other club from the site.
		if ($system_league_id > 0)
		{
			list($rules_filter, $scoring_id, $normalizer_id, $gaining_id) = Db::record(get_label('league'), 'SELECT rules, scoring_id, normalizer_id, gaining_id FROM leagues WHERE id = ?', $system_league_id);
			$rules_code = correct_rules($rules_code, $rules_filter);
		}
		else
		{
			$system_league_id = NULL;
		}
		$name_id = $names->get_id();
		if ($name_id <= 0)
		{
			throw new Exc(get_label('Please enter [0].', get_label('club name')));
		}
		Db::exec(
			get_label('club'),
			'INSERT INTO clubs (name_id, langs, rules, flags, web_site, email, phone, city_id, parent_id, scoring_id, normalizer_id, gaining_id, system_league_id, activated, currency_id) VALUES (?, ?, ?, ' . NEW_CLUB_FLAGS . ', ?, ?, ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?)',
			$name_id, $langs, $rules_code, $url, $email, $phone, $city_id, $parent_id, $scoring_id, $normalizer_id, $gaining_id, $system_league_id, $currency_id);
		list($club_id) = Db::record(get_label('club'), 'SELECT LAST_INSERT_ID()');
		$scoring_id = own_system('scorings', $scoring_id, $club_id, NULL);
		$normalizer_id = own_system('normalizers', $normalizer_id, $club_id, NULL);
		$gaining_id = own_system('gainings', $gaining_id, $club_id, NULL);
		Db::exec(get_label('club'), 'UPDATE clubs SET scoring_id = ?, normalizer_id = ?, gaining_id = ? WHERE id = ?', $scoring_id, $normalizer_id, $gaining_id, $club_id);
		
		$log_details = new stdClass();
		$log_details->name = $names->to_string();
		$log_details->name_id = $name_id;
		$log_details->langs = $langs;
		$log_details->rules_code = $rules_code;
		if (!is_null($system_league_id))
		{
			$log_details->system_league_id = $system_league_id;
		}
		$log_details->flags = NEW_CLUB_FLAGS;
		$log_details->url = $url;
		$log_details->email = $email;
		$log_details->phone = $phone;
		$log_details->city = $city_name;
		$log_details->city_id = $city_id;
		$log_details->currency_id = $currency_id;
		$log_details->scoring_id = $scoring_id;
		$log_details->normalizer_id = $normalizer_id;
		$log_details->gaining_id = $gaining_id;
		if (!is_null($parent_id))
		{
			$log_details->parent_id = $parent_id;
		}
		db_log(LOG_OBJECT_CLUB, 'created', $log_details, $club_id, $club_id);

		if (!$is_admin)
		{
			Db::exec(
				get_label('user'), 
				'INSERT INTO club_regs (user_id, club_id, flags) VALUES (?, ?, ' . (USER_CLUB_NEW_PLAYER_FLAGS | USER_PERM_PLAYER | USER_PERM_REFEREE | USER_PERM_MANAGER) . ')',
				$_profile->user_id, $club_id);
			db_log(LOG_OBJECT_USER, 'becomes club manager', NULL, $_profile->user_id, $club_id);
			if ($_profile->user_club_id == NULL)
			{
				Db::exec(get_label('user'), 'UPDATE users SET club_id = ? WHERE id = ?', $club_id, $_profile->user_id);
				$_profile->user_club_id = $club_id;
			}
		}
		$club_name = $names->names[0]->name;
		notify_admins($club_id, 'club_main.php?id=' . $club_id, function() use ($club_name, $city_name)
		{
			global $_profile;
			return get_label('[0] created the club [1] in [2].', notification_name($_profile->user_name), notification_name($club_name), notification_name($city_name));
		});
		$_profile->update_clubs();
		Db::commit();
		
		$this->response['club_id'] = $club_id;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Create club. Anyone can: the club is created at once, the user who creates it becomes its manager, and the administrators are notified by email.');
		$help->request_param('parent_id', 'Id of the parent club. 0 or negative for creating top level club.', 'top level club is created');
		$help->request_param('system_league_id', 'The system of the club: the league whose defaults the club starts from - its rules (the default rules of the site, or of the parent club, put through the rules filter of the league) and copies of its default scoring system, normalizer and gaining system. The club keeps it as its system.', 'a sub-club starts from the defaults of its parent club, any other club from the defaults of the site.');
		$help->request_param('rules_code', 'Default rules of the club.', 'the default rules of the site are used. Ignored for a sub-club, which starts from the rules of its parent.');
		$help->request_param('scoring_id', 'Default scoring system of the club; the club gets its own copy.', 'the default scoring system of the site is used. Ignored for a sub-club.');
		Names::help($help, 'Club', false);
		$help->request_param('url', 'Club web site URL.');
		$help->request_param('langs', 'Languages used in the club. A bit combination of language ids.' . valid_langs_help(), 'user profile languages are used.');
		$help->request_param('email', 'Club email.', 'user email is used.');
		$help->request_param('phone', 'Club phone. Just a text.', 'empty.');
		$help->request_param('city_id', 'City id.', '<q>city</q> and <q>country</q> must be set.');
		$help->request_param('city', 'City name. Used only when <q>city_id</q> is not set. If a city with this name is not found, new city is created.', '<q>city_id</q> must be set.');
		$help->request_param('country', 'Country name. Used only when <q>city_id</q> is not set. If a country with this name is not found, new country is created.', '<q>city_id</q> must be set.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		global $_profile, $_lang;

		$club_id = (int)get_required_param('club_id');
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);

		Db::begin();
		list($old_name_id, $old_parent_id, $old_url, $old_email, $old_phone, $old_fee, $old_currency_id, $old_langs, $old_scoring_id, $old_normalizer_id, $old_gaining_id, $old_system_league_id, $old_city_id, $old_flags, $old_rules_code, $timezone) = Db::record(get_label('club'),
			'SELECT c.name_id, c.parent_id, c.web_site, c.email, c.phone, c.fee, c.currency_id, c.langs, c.scoring_id, c.normalizer_id, c.gaining_id, c.system_league_id, ct.id, c.flags, c.rules, ct.timezone FROM clubs c JOIN cities ct ON ct.id = c.city_id WHERE c.id = ?', $club_id);
		$old_system_league_id = (int)$old_system_league_id;
		$old_rules_code = upgrade_rules_code($old_rules_code);

		$names = $this->get_names($club_id);
		$name_id = $names->get_id();
		if ($name_id <= 0)
		{
			$name_id = $old_name_id;
		}

		$old_parent_id = (int)$old_parent_id;
		$parent_id = (int)get_optional_param('parent_id', $old_parent_id);
		$url = check_url(get_optional_param('url', $old_url));
		$phone = get_optional_param('phone', $old_phone);
		$fee = (int)get_optional_param('fee', $old_fee);
		if ($fee < 0)
		{
			$fee = NULL;
		}
		$currency_id = get_optional_param('currency_id', $old_currency_id);
		if ($currency_id <= 0)
		{
			$currency_id = NULL;
		}
		// The default systems of a club are its own: someone else's becomes a copy - see own_system().
		$scoring_id = (int)get_optional_param('scoring_id', $old_scoring_id);
		if ($scoring_id != $old_scoring_id)
		{
			$scoring_id = own_system('scorings', $scoring_id, $club_id, NULL);
		}
		$normalizer_id = (int)get_optional_param('normalizer_id', $old_normalizer_id);
		// There is always a default normalizer - a tournament is the one that can go without.
		if ($normalizer_id <= 0)
		{
			$normalizer_id = $old_normalizer_id;
		}
		else if ($normalizer_id != $old_normalizer_id)
		{
			$normalizer_id = own_system('normalizers', $normalizer_id, $club_id, NULL);
		}
		$gaining_id = (int)get_optional_param('gaining_id', $old_gaining_id);
		if ($gaining_id <= 0)
		{
			$gaining_id = $old_gaining_id;
		}
		else if ($gaining_id != $old_gaining_id)
		{
			$gaining_id = own_system('gainings', $gaining_id, $club_id, NULL);
		}
		$langs = (int)get_optional_param('langs', $old_langs);
		if ($langs == 0)
		{
			throw new Exc(get_label('Please select at least one language.'));
		}
		
		$email = get_optional_param('email', $old_email);
		if ($email != $old_email && !empty($email) && !is_email($email))
		{
			throw new Exc(get_label('[0] is not a valid email address.', $email));
		}
		
		$city_id = (int)get_optional_param('city_id', -1);
		
		if ($city_id <= 0)
		{
			$city = get_optional_param('city');
			if (!empty($city))
			{
				$city_id = retrieve_city_id($city, retrieve_country_id(get_optional_param('country')), $timezone);
			}
			if ($city_id <= 0)
			{
				$city_id = $old_city_id;
			}
		}
		
		$flags = $old_flags;
		// A code of the rules as it was before an option was added is taken too, and made the code of now - as
		// everywhere else rules come in (api/ops/event.php, tournament.php); what is not a code is refused.
		$rules_code = check_rules_code(get_optional_param('rules_code', $old_rules_code));

		// The system of the club. When it changes the club takes the defaults of the new one: of a
		// league - its rules, which are the rules of the club put through the filter of the league,
		// and copies of its systems; of none - the defaults of the parent club for a sub-club, of the
		// site for any other club. What the club had stays with it: the systems as its other systems,
		// the rules as named rules.
		$system_league_id = (int)get_optional_param('system_league_id', $old_system_league_id);
		if ($system_league_id < 0)
		{
			$system_league_id = 0;
		}
		if ($system_league_id != $old_system_league_id)
		{
			if ($system_league_id > 0)
			{
				list($system_name, $rules_filter, $new_scoring_id, $new_normalizer_id, $new_gaining_id) = Db::record(get_label('league'), 'SELECT n.name, l.rules, l.scoring_id, l.normalizer_id, l.gaining_id FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $system_league_id);
				$rules_code = correct_rules(upgrade_rules_code($rules_code), $rules_filter);
			}
			else if ($parent_id > 0)
			{
				list($system_name, $rules_code, $new_scoring_id, $new_normalizer_id, $new_gaining_id) = Db::record(get_label('club'),
					'SELECT n.name, c.rules, c.scoring_id, c.normalizer_id, c.gaining_id'.
					' FROM clubs c'.
					' JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0'.
					' WHERE c.id = ?', $parent_id);
				$rules_code = upgrade_rules_code($rules_code);
			}
			else
			{
				$system_name = PRODUCT_NAME;
				$rules_code = get_site_rules();
				$new_scoring_id = get_site_scoring_id();
				$new_normalizer_id = get_site_normalizer_id();
				$new_gaining_id = get_site_gaining_id();
			}
			if ($rules_code != $old_rules_code)
			{
				$rules_name = get_label('Rules before [0]', $system_name);
				for ($i = 2; ; ++$i)
				{
					$query = new DbQuery('SELECT r.id FROM rules r JOIN names n ON n.id = r.name_id WHERE r.club_id = ? AND n.name = ?', $club_id, $rules_name);
					if (!$query->next())
					{
						break;
					}
					$rules_name = get_label('Rules before [0]', $system_name) . ' (' . $i . ')';
				}
				Db::exec(get_label('rules'), 'INSERT INTO rules (club_id, league_id, name_id, rules) VALUES (?, NULL, ?, ?)', $club_id, Names::get_single_id($rules_name, get_label('Rules name')), $old_rules_code);
			}
			$scoring_id = own_system_unless_same('scorings', $new_scoring_id, $old_scoring_id, $club_id, NULL);
			$normalizer_id = own_system_unless_same('normalizers', $new_normalizer_id, $old_normalizer_id, $club_id, NULL);
			$gaining_id = own_system_unless_same('gainings', $new_gaining_id, $old_gaining_id, $club_id, NULL);
		}
		
		Db::exec(
			get_label('club'), 
			'UPDATE clubs SET activated = UNIX_TIMESTAMP(), name_id = ?, web_site = ?, langs = ?, email = ?, phone = ?, fee = ?, currency_id = ?, city_id = ?, scoring_id = ?, normalizer_id = ?, gaining_id = ?, system_league_id = ?, flags = ?, rules = ? WHERE id = ?',
			$name_id, $url, $langs, $email, $phone, $fee, $currency_id, $city_id, $scoring_id, $normalizer_id, $gaining_id, $system_league_id > 0 ? $system_league_id : NULL, $flags, $rules_code, $club_id);
		if (Db::affected_rows() > 0)
		{
			list($city_name) = Db::record(get_label('city'), 'SELECT n.name FROM cities c JOIN names n ON n.id = c.name_id AND (n.langs & ' . LANG_ENGLISH . ') <> 0 WHERE c.id = ?', $city_id);
			$log_details = new stdClass();
			if ($old_name_id != $name_id)
			{
				$log_details->name = $names->to_string();
				$log_details->name_id = $name_id;
			}
			if ($old_url != $url)
			{
				$log_details->url = $url;
			}
			if ($old_langs != $langs)
			{
				$log_details->langs = $langs;
			}
			if ($old_email != $email)
			{
			$log_details->email = $email;
			}
			if ($old_fee != $fee)
			{
				$log_details->fee = $fee;
			}
			if ($old_currency_id != $currency_id)
			{
				$log_details->currency_id = $currency_id;
			}
			if ($old_city_id != $city_id)
			{
				$log_details->city = $city_name;
				$log_details->city_id = $city_id;
			}
			if ($old_scoring_id != $scoring_id)
			{
				$log_details->scoring_id = $scoring_id;
			}
			if ($old_normalizer_id != $normalizer_id)
			{
				$log_details->normalizer_id = $normalizer_id;
			}
			if ($old_gaining_id != $gaining_id)
			{
				$log_details->gaining_id = $gaining_id;
			}
			if ($old_rules_code != $rules_code)
			{
				$log_details->rules_code = $rules_code;
			}
			if ($old_system_league_id != $system_league_id)
			{
				$log_details->system_league_id = $system_league_id;
			}
			if ($old_flags != $flags)
			{
				$log_details->flags = $flags;
			}
			db_log(LOG_OBJECT_CLUB, 'changed', $log_details, $club_id, $club_id);
		}

		if (isset($_REQUEST['address_id']))
		{
			set_club_default_address($club_id, (int)$_REQUEST['address_id']);
		}

		if ($old_parent_id != $parent_id)
		{
			if ($old_parent_id > 0)
			{
				check_permissions(PERMISSION_CLUB_MANAGER, $old_parent_id);
			}
			if ($parent_id > 0)
			{
				check_permissions(PERMISSION_CLUB_MANAGER, $parent_id);
			}
			else
			{
				$parent_id = NULL;
			}
			
			Db::exec(get_label('club'), 'UPDATE clubs SET activated = UNIX_TIMESTAMP(), parent_id = ? WHERE id = ?', $parent_id, $club_id);
			$log_details = new stdClass();
			$log_details->parent_id = $parent_id;
			if (!is_null($parent_id) && $parent_id > 0)
			{
				$log_details->parent_name = $_profile->clubs[$parent_id]->name;
			}
			db_log(LOG_OBJECT_CLUB, 'became subclub', $log_details, $club_id, $club_id);
			db_log(LOG_OBJECT_CLUB, 'became subclub', NULL, $club_id, $parent_id);
		}
		
		Db::commit();
			
		$_profile->update_clubs();
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Change club record.');
		$help->request_param('club_id', 'Club id.');
		Names::help($help, 'Club', true);
		$help->request_param('parent_id', 'Id of the parent club. 0 or negative for changing to top level club.', 'remains the same');
		$help->request_param('system_league_id', 'The system of the club: a league, or 0 for none. When it changes the club takes the defaults of the new one - of a league its rules (the rules of the club put through the rules filter of the league) and copies of its default scoring system, normalizer and gaining system; of none the defaults of the parent club for a sub-club, of the site for any other club. The former default systems stay with the club as its other systems; the former default rules, if they change, are kept as named rules of the club. When it changes it overrides <q>rules_code</q>, <q>scoring_id</q>, <q>normalizer_id</q> and <q>gaining_id</q>.', 'remains the same, and so do the defaults.');
		$help->request_param('url', 'Club web site URL.', 'remains the same.');
		$help->request_param('langs', 'Languages used in the club. A bit combination of language ids.' . valid_langs_help(), 'remains the same.');
		$help->request_param('email', 'Club email.', 'remains the same.');
		$help->request_param('phone', 'Club phone. Just a text.', 'remains the same.');
		$help->request_param('city_id', 'City id.', 'remains the same unless <q>city</q> and <q>country</q> are set.');
		$help->request_param('city', 'City name. Used only when <q>city_id</q> is not set. If a city with this name is not found, new city is created.', 'city remains the same unless <q>city_id</q> is set.');
		$help->request_param('country', 'Country name. Used only when <q>city_id</q> is not set. If a country with this name is not found, new country is created.', 'city remains the same unless <q>city_id</q> is set.');
		$help->request_param('scoring_id', 'Default scoring system for the club. This scoring system is suggested by default to all new tournaments of the club. The default scoring system of a club is its own: if this one belongs to someone else, the club gets a copy of it.', 'remains the same.');
		$help->request_param('normalizer_id', 'Default scoring normalizer for the club. This scoring normalizer is suggested by default to all new tournaments of the club. As with the scoring system, the club gets a copy of a normalizer of someone else.', 'remains the same.');
		$help->request_param('gaining_id', 'Default gaining system for the club. It is suggested by default to all new series of the club. As with the scoring system, the club gets a copy of a gaining system of someone else.', 'remains the same.');
		$help->request_param('fee', 'Admition rate for a common event.', 'remains the same.');
		$help->request_param('currency_id', 'Currency used in the club.', 'remains the same.');
		$help->request_param('address_id', 'Default address of the club: the forms of new events and tournaments offer it first. An address of the club that is used; 0 for none.', 'remains the same.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// close
	//-------------------------------------------------------------------------------------------------------
	function close_op()
	{
		global $_profile;
		
		$club_id = (int)get_required_param('club_id');
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		
		Db::begin();
		Db::exec(get_label('club'), 'UPDATE clubs SET flags = flags | ' . CLUB_FLAG_CLOSED . ' WHERE id = ?', $club_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_CLUB, 'closed', NULL, $club_id, $club_id);
		}
		Db::commit();
		$_profile->update_clubs();
	}
	
	function close_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Close the existing club.');
		$help->request_param('club_id', 'Club id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// restore
	//-------------------------------------------------------------------------------------------------------
	function restore_op()
	{
		global $_profile;
		
		$club_id = (int)get_required_param('club_id');
		if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
		{
			// it is possible that the permission is missing because the club is closed
			$query = new DbQuery(
				'SELECT * FROM club_regs WHERE user_id = ? AND club_id = ? AND (flags & ' . USER_PERM_MANAGER . ') <> 0',
				$_profile->user_id, $club_id);
			if (!$query->next())
			{
				if ($_profile == NULL)
				{
					throw new LoginExc();
				}
				throw new FatalExc(get_label('No permissions'));
			}
		}
		
		Db::begin();
		Db::exec(get_label('club'), 'UPDATE clubs SET flags = flags & ~' . CLUB_FLAG_CLOSED . ', activated = UNIX_TIMESTAMP() WHERE id = ?', $club_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_CLUB, 'restored', NULL, $club_id, $club_id);
		}
		Db::commit();
		$_profile->update_clubs();
	}
	
	function restore_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Reopen closed club.');
		$help->request_param('club_id', 'Club id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// add_member
	//-------------------------------------------------------------------------------------------------------
	function add_member_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != NULL)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$club_id = (int)get_required_param('club_id');
		
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $club_id);

		$flags = (int)get_optional_param('access_flags', USER_PERM_PLAYER) & USER_PERM_MASK;
		if ($flags == 0)
		{
			throw new Exc(get_label('Please choose at least one role for the user.'));
		}
		// A user joining by themselves joins as a player: the other roles are for the managers to give.
		if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
		{
			$flags = USER_PERM_PLAYER;
		}
		$flags += USER_CLUB_NEW_PLAYER_FLAGS;

		Db::begin();
		list ($count) = Db::record(get_label('membership'), 'SELECT count(*) FROM club_regs WHERE user_id = ? AND club_id = ?', $user_id, $club_id);
		if ($count == 0)
		{
			// The first club the user joins becomes their main club.
			list ($membership_count) = Db::record(get_label('membership'), 'SELECT count(*) FROM club_regs WHERE user_id = ?', $user_id);
			Db::exec(get_label('membership'), 'INSERT INTO club_regs (user_id, club_id, flags) values (?, ?, ?)', $user_id, $club_id, $flags);
			db_log(LOG_OBJECT_USER, 'joined club', NULL, $user_id, $club_id);
			if ($membership_count == 0)
			{
				Db::exec(get_label('user'), 'UPDATE users SET club_id = ? WHERE id = ?', $club_id, $user_id);
				if ($user_id == $owner_id)
				{
					$_profile->user_club_id = $club_id;
				}
			}
			if ($user_id == $owner_id)
			{
				$_profile->update_clubs();
			}
		}
		Db::commit();
		
		$this->response['club_id'] = $club_id;
		$this->response['user_id'] = $user_id;
	}
	
	function add_member_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, 'Make user a club member.');
		$help->request_param('user_id', 'User id. If the user is a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('club_id', 'Club id.');
		$help->request_param('access_flags', 'A bit-set of user permissions in the club. 1 - player; 2 - referee; 4 - manager. Managers only: a user joining by themselves joins as a player.', '1 - player.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('club_id', 'Club id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// remove_member
	//-------------------------------------------------------------------------------------------------------
	function remove_member_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != NULL)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$club_id = (int)get_required_param('club_id');
		
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $club_id);
		
		Db::begin();
		Db::exec(get_label('membership'), 'DELETE FROM club_regs WHERE user_id = ? AND club_id = ?', $user_id, $club_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_USER, 'left club', NULL, $user_id, $club_id);
		}
		// Quitting the main club leaves the user without a main club.
		Db::exec(get_label('user'), 'UPDATE users SET club_id = NULL WHERE id = ? AND club_id = ?', $user_id, $club_id);
		Db::commit();
		if ($user_id == $owner_id)
		{
			if ($_profile->user_club_id == $club_id)
			{
				$_profile->user_club_id = NULL;
			}
			$_profile->update_clubs();
		}
		
		$this->response['club_id'] = $club_id;
		$this->response['user_id'] = $user_id;
	}
	
	function remove_member_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, 'Remove user from the members of the club.');
		$help->request_param('user_id', 'User id. If the user is not a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('club_id', 'Club id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('club_id', 'Club id.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Club Operations', CURRENT_VERSION);

?>