<?php

require_once '../../include/api.php';
require_once '../../include/notification.php';
require_once '../../include/address.php';
require_once '../../include/event.php';
require_once '../../include/url.php';
require_once '../../include/scoring.php';
require_once '../../include/gaining.php';
require_once '../../include/image.php';
require_once '../../include/rules.php';
require_once '../../include/names.php';
require_once '../../include/league_criteria.php';

define('CURRENT_VERSION', 0);

class ApiPage extends OpsApiPageBase
{
	// A new league gets its own copies of the default systems of the site - see own_system().
	private static function own_systems($league_id)
	{
		$scoring_id = own_system('scorings', get_site_scoring_id(), NULL, $league_id);
		$normalizer_id = own_system('normalizers', get_site_normalizer_id(), NULL, $league_id);
		$gaining_id = own_system('gainings', get_site_gaining_id(), NULL, $league_id);
		Db::exec(get_label('league'), 'UPDATE leagues SET scoring_id = ?, normalizer_id = ?, gaining_id = ? WHERE id = ?', $scoring_id, $normalizer_id, $gaining_id, $league_id);
	}

	// The names of the league: "name" for all languages and "name_xx" for a language that has its
	// own, taken from the request. Names checks the ones of the languages and that none of them is
	// used by another league; the one for all languages is checked here.
	private function get_names($league_id = 0)
	{
		$names = new Names(0, get_label('league name'), 'leagues', $league_id);
		if (count($names->names) > 0)
		{
			$name = trim($names->names[0]->name);
			if ($name == '')
			{
				throw new Exc(get_label('Please enter [0].', get_label('league name')));
			}
			check_name($name, get_label('league name'));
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

		$url = get_optional_param('url');
		$phone = get_optional_param('phone');
		$langs = (int)get_optional_param('langs', $_profile->user_langs);
		if ($langs == 0)
		{
			throw new Exc(get_label('Please select at least one language.'));
		}
		$flags = (int)get_optional_param('flags', NEW_LEAGUE_FLAGS);
		$flags = ($flags & LEAGUE_EDITABLE_MASK) + (NEW_LEAGUE_FLAGS & ~LEAGUE_EDITABLE_MASK);
		// Only an administrator makes a league global: its systems are offered to every club.
		if (!$_profile->is_admin())
		{
			$flags &= ~LEAGUE_FLAG_GLOBAL;
		}

		$email = trim(get_optional_param('email', $_profile->user_email));
		if (!empty($email) && !is_email($email))
		{
			throw new Exc(get_label('[0] is not a valid email address.', $email));
		}

		Db::begin();
		$names = $this->get_names();
		if (count($names->names) == 0)
		{
			throw new Exc(get_label('Please enter [0].', get_label('league name')));
		}
		// Made at once, by anyone: whoever makes it manages it, and the administrators are told.
		$name = $names->names[0]->name;
		$name_id = $names->get_id();
		Db::exec(
			get_label('league'),
			'INSERT INTO leagues (name_id, langs, flags, web_site, email, phone, rules, scoring_id, normalizer_id, gaining_id) VALUES (?, ?, ?, ?, ?, ?, \'{}\', ?, ?, ?)',
			$name_id, $langs, $flags, $url, $email, $phone, get_site_scoring_id(), NULL, get_site_gaining_id());
		list ($league_id) = Db::record(get_label('league'), 'SELECT LAST_INSERT_ID()');
		self::own_systems($league_id);

		$log_details = new stdClass();
		$log_details->name = $names->to_string();
		$log_details->name_id = $name_id;
		$log_details->langs = $langs;
		$log_details->flags = NEW_LEAGUE_FLAGS;
		$log_details->url = $url;
		$log_details->email = $email;
		$log_details->phone = $phone;
		db_log(LOG_OBJECT_LEAGUE, 'created', $log_details, $league_id, NULL, $league_id);

		if (!$_profile->is_admin())
		{
			Db::exec(get_label('user'),
				'INSERT INTO league_managers (league_id, user_id, flags) VALUES (?, ?, ?)' .
				' ON DUPLICATE KEY UPDATE flags = flags | VALUES(flags)',
				$league_id, $_profile->user_id, USER_PERM_MANAGER);
			db_log(LOG_OBJECT_USER, 'becomes league manager', NULL, $_profile->user_id, NULL, $league_id);
		}
		notify_admins($league_id, 'league_main.php?id=' . $league_id, function() use ($name)
		{
			global $_profile;
			return get_label('[0] created the league [1].', notification_name($_profile->user_name), notification_name($name));
		});
		$this->response['league_id'] = $league_id;
		Db::commit();
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Create league. Anyone can: the league is created at once, the user who creates it becomes its manager, and the administrators are notified by email.');
		Names::help($help, 'League', false);
		$help->request_param('url', 'League web site URL.');
		$help->request_param('langs', 'Languages used in the league. A bit combination of language ids.' . valid_langs_help());
		$help->request_param('email', 'League email.', 'user email is used.');
		$help->request_param('phone', 'League phone. Just a text.', 'empty.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		global $_profile;
		
		$league_id = (int)get_required_param('league_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		Db::begin();
		list($old_name_id, $old_url, $old_email, $old_phone, $old_langs, $old_scoring_id, $old_normalizer_id, $old_gaining_id, $old_rules, $old_flags, $old_criteria) = Db::record(get_label('league'),
			'SELECT name_id, web_site, email, phone, langs, scoring_id, normalizer_id, gaining_id, rules, flags, club_criteria FROM leagues WHERE id = ?', $league_id);

		$names = $this->get_names($league_id);
		$name_id = $names->get_id();
		if ($name_id <= 0)
		{
			$name_id = $old_name_id;
		}
		
		$url = check_url(get_optional_param('url', $old_url));
		$phone = get_optional_param('phone', $old_phone);
		// The default systems of a league are its own: someone else's becomes a copy - see own_system().
		$scoring_id = (int)get_optional_param('scoring_id', $old_scoring_id);
		if ($scoring_id != $old_scoring_id)
		{
			$scoring_id = own_system('scorings', $scoring_id, NULL, $league_id);
		}
		$normalizer_id = (int)get_optional_param('normalizer_id', $old_normalizer_id);
		// There is always a default normalizer - a tournament is the one that can go without.
		if ($normalizer_id <= 0)
		{
			$normalizer_id = $old_normalizer_id;
		}
		else if ($normalizer_id != $old_normalizer_id)
		{
			$normalizer_id = own_system('normalizers', $normalizer_id, NULL, $league_id);
		}
		$gaining_id = (int)get_optional_param('gaining_id', $old_gaining_id);
		if ($gaining_id <= 0)
		{
			$gaining_id = $old_gaining_id;
		}
		else if ($gaining_id != $old_gaining_id)
		{
			$gaining_id = own_system('gainings', $gaining_id, NULL, $league_id);
		}
		$langs = (int)get_optional_param('langs', $old_langs);
		$flags = (int)get_optional_param('flags', $old_flags);
		if ($_profile->is_admin())
		{
			$flags = ($flags & LEAGUE_EDITABLE_MASK) + ($old_flags & ~LEAGUE_EDITABLE_MASK);
		}
		else
		{
			// return when there will be more editable flags
			// $flags = ($flags & (LEAGUE_EDITABLE_MASK & ~LEAGUE_FLAG_GLOBAL) + ($old_flags & ~(LEAGUE_EDITABLE_MASK & ~LEAGUE_FLAG_GLOBAL));
			$flags = $old_flags;
		}
		
		$rules = rules_filter_to_json(get_optional_param('rules', $old_rules));
		
		// The conditions of joining come as json - see include/league_criteria.php - and are stored
		// the way it writes them: what does not make sense is dropped.
		$criteria = $old_criteria;
		if (isset($_REQUEST['club_criteria']))
		{
			$c = new LeagueCriteria(NULL, $langs);
			$c->set(json_decode($_REQUEST['club_criteria'], true));
			$criteria = $c->to_json();
		}
		
		if ($langs == 0)
		{
			throw new Exc(get_label('Please select at least one language.'));
		}
		
		$email = get_optional_param('email', $old_email);
		if ($email != $old_email && !empty($email) && !is_email($email))
		{
			throw new Exc(get_label('[0] is not a valid email address.', $email));
		}
		
		Db::exec(
			get_label('league'), 
			'UPDATE leagues SET name_id = ?, web_site = ?, langs = ?, email = ?, phone = ?, scoring_id = ?, normalizer_id = ?, gaining_id = ?, rules = ?, flags = ?, club_criteria = ? WHERE id = ?',
			$name_id, $url, $langs, $email, $phone, $scoring_id, $normalizer_id, $gaining_id, $rules, $flags, $criteria, $league_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			if ($name_id != $old_name_id)
			{
				$log_details->name = $names->to_string();
				$log_details->name_id = $name_id;
			}
			if ($url != $old_url)
			{
				$log_details->url = $url;
			}
			if ($langs != $old_langs)
			{
				$log_details->langs = $langs;
			}
			if ($email != $old_email)
			{
				$log_details->email = $email;
			}
			if ($phone != $old_phone)
			{
				$log_details->phone = $phone;
			}
			if ($rules != $old_rules)
			{
				$log_details->rules = $rules;
			}
			if ($criteria != $old_criteria)
			{
				$log_details->club_criteria = $criteria;
			}
			if ($old_flags != $flags)
			{
				$log_details->flags = $flags;
			}
			if ($scoring_id != $old_scoring_id)
			{
				$log_details->scoring_id = $scoring_id;
			}
			if ($normalizer_id != $old_normalizer_id)
			{
				$log_details->normalizer_id = $normalizer_id;
			}
			if ($gaining_id != $old_gaining_id)
			{
				$log_details->gaining_id = $gaining_id;
			}
			db_log(LOG_OBJECT_LEAGUE, 'changed', $log_details, $league_id, NULL, $league_id);
		}
		
		Db::commit();
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Change league record.');
		$help->request_param('league_id', 'League id.');
		Names::help($help, 'League', true);
		$help->request_param('url', 'League web site URL.', 'remains the same.');
		$help->request_param('langs', 'Languages used in the league. A bit combination of language ids.' . valid_langs_help(), 'remains the same.');
		$help->request_param('email', 'League email.', 'remains the same.');
		$help->request_param('phone', 'League phone. Just a text.', 'remains the same.');
		api_rules_filter_help($help->request_param('rules', 'Game rules filter. Specifies what rules are allowed in the league. Contains json. Example: { "split_on_four": true, "extra_points": ["fiim", "maf-club"] } - linching 2 players on 4 must be allowed; extra points assignment is allowed in ФИИМ or maf-club styles, but no others.'));

		$help->request_param('club_criteria', 'The conditions a club has to meet to join the league by itself. Contains json; every field is optional, a missing one asks for nothing. <q>self_join</q> - false when only the league managers add clubs; <q>countries</q>, <q>cities</q> - arrays of ids, the club has to be in one of them (a city takes in the towns of its area); <q>period</q> - months the activity is counted over, 12 by default; <q>games</q>, <q>events</q> (game days, not tournament rounds), <q>tournaments</q> - how many the club had in the period; <q>players</q> - players with at least <q>player_games</q> (1 by default) games in the club in the period; <q>age</q> - months since the first game of the club; <q>langs</q> - true when the club has to use a language of the league. League managers are not held by them. Example: { "countries": [2], "period": 6, "games": 20, "players": 10, "player_games": 3 }', 'remains the same.');
		$help->request_param('scoring_id', 'Default tournament scoring system for the league. This scoring system is suggested by default to all new tournaments of the league.', 'remains the same.');
		$help->request_param('normalizer_id', 'Default tournament scoring normalizer for the league. This scoring normalizer is suggested by default to all new tournaments of the league. As with the scoring system, the league gets a copy of a normalizer of someone else.', 'remains the same.');
		$help->request_param('gaining_id', 'Default gaining system for the league. It is suggested by default to all new series of the league. As with the scoring system, the league gets a copy of a gaining system of someone else.', 'remains the same.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// close
	//-------------------------------------------------------------------------------------------------------
	function close_op()
	{
		global $_profile;
		
		$league_id = (int)get_required_param('league_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		Db::begin();
		Db::exec(get_label('league'), 'UPDATE leagues SET flags = flags | ' . LEAGUE_FLAG_CLOSED . ' WHERE id = ?', $league_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_LEAGUE, 'closed', NULL, $league_id, NULL, $league_id);
		}
		Db::commit();
	}
	
	function close_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Close the existing league.');
		$help->request_param('league_id', 'League id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// restore
	//-------------------------------------------------------------------------------------------------------
	function restore_op()
	{
		global $_profile;
		
		$league_id = (int)get_required_param('league_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		Db::begin();
		Db::exec(get_label('league'), 'UPDATE leagues SET flags = flags & ~' . LEAGUE_FLAG_CLOSED . ' WHERE id = ?', $league_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_LEAGUE, 'restored', NULL, $league_id, NULL, $league_id);
		}
		Db::commit();
	}
	
	function restore_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Reopen closed league.');
		$help->request_param('league_id', 'League id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// add_manager
	//-------------------------------------------------------------------------------------------------------
	function add_manager_op()
	{
		global $_profile;
		
		$league_id = (int)get_required_param('league_id');
		$user_id = (int)get_required_param('user_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		// One row per user and league, carrying the permissions they have in it, so this adds the
		// manager bit to a row that may be there already for something else.
		Db::begin();
		Db::exec(get_label('league'),
			'INSERT INTO league_managers (league_id, user_id, flags) VALUES (?, ?, ?)' .
			' ON DUPLICATE KEY UPDATE flags = flags | VALUES(flags)',
			$league_id, $user_id, USER_PERM_MANAGER);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_USER, 'becomes league manager', NULL, $user_id, NULL, $league_id);
		}
		Db::commit();
	}
	
	function add_manager_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Grand league manager permission to a user.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('user_id', 'User id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// remove_manager
	//-------------------------------------------------------------------------------------------------------
	function remove_manager_op()
	{
		global $_profile;
		
		$league_id = (int)get_required_param('league_id');
		$user_id = (int)get_required_param('user_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		// Only the manager bit: a user who also referees the league stays on it as a referee.
		// With nothing left they are off the league altogether.
		Db::begin();
		Db::exec(get_label('league'),
			'UPDATE league_managers SET flags = flags & ~' . USER_PERM_MANAGER . ' WHERE league_id = ? AND user_id = ?',
			$league_id, $user_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_USER, 'removed from league managers', NULL, $user_id, NULL, $league_id);
		}
		Db::exec(get_label('league'), 'DELETE FROM league_managers WHERE league_id = ? AND user_id = ? AND flags = 0', $league_id, $user_id);
		Db::commit();
	}
	
	function remove_manager_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Revoke league manager permission from a user.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('user_id', 'User id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// add_user
	//-------------------------------------------------------------------------------------------------------
	function add_user_op()
	{
		$league_id = (int)get_required_param('league_id');
		$user_id = (int)get_required_param('user_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		// A league has no players and no competitions of its own - only the people running it.
		$flags = (int)get_optional_param('access_flags', USER_PERM_REFEREE) & (USER_PERM_MANAGER | USER_PERM_REFEREE);
		if ($flags == 0)
		{
			throw new Exc(get_label('Please choose at least one role for the user.'));
		}
		
		Db::begin();
		Db::exec(get_label('league'),
			'INSERT INTO league_managers (league_id, user_id, flags) VALUES (?, ?, ?)' .
			' ON DUPLICATE KEY UPDATE flags = flags | VALUES(flags)',
			$league_id, $user_id, $flags);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->league_id = $league_id;
			$log_details->league_flags = $flags;
			db_log(LOG_OBJECT_USER, 'permissions changed', $log_details, $user_id, NULL, $league_id);
		}
		Db::commit();
		
		$this->response['league_id'] = $league_id;
		$this->response['user_id'] = $user_id;
	}
	
	function add_user_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Give a user permissions in a league. A referee of the league referees every tournament played in any series of the league - including the subseries that belong to the league itself, and no subseries of another league.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('user_id', 'User id.');
		$help->request_param('access_flags', 'What the user becomes in the league, as a bit combination of: ' . USER_PERM_REFEREE . ' - a referee; ' . USER_PERM_MANAGER . ' - a manager. At least one of them is required. Nothing a user already has is taken away.', 'is ' . USER_PERM_REFEREE . ' - a referee.');
		$help->response_param('league_id', 'League id.');
		$help->response_param('user_id', 'User id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// remove_user
	//-------------------------------------------------------------------------------------------------------
	function remove_user_op()
	{
		$league_id = (int)get_required_param('league_id');
		$user_id = (int)get_required_param('user_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER, $league_id);
		
		Db::begin();
		Db::exec(get_label('league'), 'DELETE FROM league_managers WHERE league_id = ? AND user_id = ?', $league_id, $user_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->league_id = $league_id;
			$log_details->league_flags = 0;
			db_log(LOG_OBJECT_USER, 'permissions changed', $log_details, $user_id, NULL, $league_id);
		}
		Db::commit();
	}
	
	function remove_user_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER, 'Take a user off a league, with every permission they had in it.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('user_id', 'User id.');
		return $help;
	}
	
	// Tells the managers of the other side that a club joined the league or left it - the managers of
	// the league ($to_league) or of the club. $what is what happened: club_add_league,
	// league_add_club, league_remove_club, club_remove_league. Every manager gets the club and the
	// league named in their own language.
	private static function notify_managers($to_league, $what, $league_id, $club_id, $message = '')
	{
		global $_profile;

		if ($to_league)
		{
			$query = new DbQuery(
				'SELECT u.id, u.def_lang'.
				' FROM league_managers l'.
				' JOIN users u ON u.id = l.user_id'.
				// The managers, not the referees: a row of league_managers may give a referee only, who
				// cannot add a club or remove it - and is not told that they can.
				' WHERE l.league_id = ? AND (l.flags & ' . USER_PERM_MANAGER . ') <> 0 AND u.id <> ?', $league_id, $_profile->user_id);
		}
		else
		{
			$query = new DbQuery(
				'SELECT u.id, u.def_lang'.
				' FROM club_regs uc'.
				' JOIN users u ON uc.user_id = u.id'.
				' WHERE uc.club_id = ? AND (uc.flags & ' . USER_PERM_MANAGER . ') <> 0 AND u.id <> ?', $club_id, $_profile->user_id);
		}
		while ($row = $query->next())
		{
			list($user_id, $user_lang) = $row;
			$text = in_lang($user_lang, function() use ($what, $league_id, $club_id, $message)
			{
				global $_profile, $_lang;
				list($club_name_id) = Db::record(get_label('club'), 'SELECT name_id FROM clubs WHERE id = ?', $club_id);
				list($league_name_id) = Db::record(get_label('league'), 'SELECT name_id FROM leagues WHERE id = ?', $league_id);
				$sender = notification_name($_profile->user_name);
				$club = notification_name(notification_name_of($club_name_id, $_lang));
				$league = notification_name(notification_name_of($league_name_id, $_lang));
				switch ($what)
				{
					case 'club_add_league':
						return get_label('[0] added their club [1] to the league [2]. If the club should not be in the league, you can remove it.', $sender, $club, $league);
					case 'league_add_club':
						return get_label('[0] added your club [1] to the league [2]. If your club should not be in the league, you can remove it.', $sender, $club, $league);
				}
				$quote = empty($message) ? '' : ' ' . notification_quote($message);
				if ($what == 'league_remove_club')
				{
					return get_label('[0] removed their club [1] from the league [2].', $sender, $club, $league) . $quote;
				}
				return get_label('[0] removed your club [1] from the league [2].', $sender, $club, $league) . $quote;
			});
			notify($user_id, NOTIFICATION_LEAGUE_CLUB, $league_id, $text, 'league_clubs.php?id=' . $league_id);
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// add_club
	//-------------------------------------------------------------------------------------------------------
	function add_club_op()
	{
		global $_lang;

		$league_id = (int)get_required_param('league_id');
		$club_id = (int)get_required_param('club_id');
		check_permissions(PERMISSION_LEAGUE_MANAGER | PERMISSION_CLUB_MANAGER, $club_id, $league_id);

		// A club joins by itself only a league that lets it, and only if it meets the conditions of
		// the league; the managers of the league add any club.
		if (!is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
		{
			list($league_name) = Db::record(get_label('league'), 'SELECT n.name FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE l.id = ?', $league_id);
			$criteria = LeagueCriteria::load($league_id);
			if (!$criteria->self_join)
			{
				throw new Exc(get_label('Only the managers of [0] add clubs to it.', $league_name));
			}
			$failures = $criteria->failures($club_id);
			if (count($failures) > 0)
			{
				throw new Exc(get_label('The club does not meet the conditions of [0]:', $league_name) . ' ' . implode(' ', $failures));
			}
		}

		Db::begin();
		$query = new DbQuery('SELECT club_id FROM league_clubs WHERE league_id = ? AND club_id = ?', $league_id, $club_id);
		if (!$query->next())
		{
			Db::exec(get_label('league'), 'INSERT INTO league_clubs (league_id, club_id, flags) VALUES (?, ?, 0)', $league_id, $club_id);

			// Nobody is asked: the club is in. The managers of the other side are told, with a link to
			// the clubs of the league, where they can take it out.
			if (!is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
			{
				self::notify_managers(true, 'club_add_league', $league_id, $club_id);
			}
			if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
			{
				self::notify_managers(false, 'league_add_club', $league_id, $club_id);
			}
		}
		Db::commit();
	}

	function add_club_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER | PERMISSION_CLUB_MANAGER, 'Adds a club to a league. A manager of the club adds it to a league, a manager of the league adds a club to it; the club is a member at once. When a club manager adds it, the league managers are notified; when a league manager does, the club managers are. Either of them can take the club out of the league (<q>remove_club</q>). A user who manages both just adds it. Nothing happens if the club is a member already.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('club_id', 'Club id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// remove_club
	//-------------------------------------------------------------------------------------------------------
	function remove_club_op()
	{
		$league_id = (int)get_required_param('league_id');
		$club_id = (int)get_required_param('club_id');
		$message = prepare_message(get_optional_param('message'));
		check_permissions(PERMISSION_LEAGUE_MANAGER | PERMISSION_CLUB_MANAGER, $club_id, $league_id);

		Db::begin();
		Db::exec(get_label('league'), 'DELETE FROM league_clubs WHERE league_id = ? AND club_id = ?', $league_id, $club_id);
		if (Db::affected_rows() > 0)
		{
			if (!is_permitted(PERMISSION_LEAGUE_MANAGER, $league_id))
			{
				self::notify_managers(true, 'league_remove_club', $league_id, $club_id, $message);
			}
			if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
			{
				self::notify_managers(false, 'club_remove_league', $league_id, $club_id, $message);
			}
		}
		Db::commit();
	}

	function remove_club_op_help()
	{
		$help = new ApiHelp(PERMISSION_LEAGUE_MANAGER | PERMISSION_CLUB_MANAGER, 'Removes a club from a league. If this is request of a club manager, all league managers are notified. It it is a request of a league manager, all club managers are notified. If a user has both priviledges, club is just removed without any notifications.');
		$help->request_param('league_id', 'League id.');
		$help->request_param('club_id', 'Club id.');
		$help->request_param('message', 'Message containing explanation why club was removed.', 'empty.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('League Operations', CURRENT_VERSION);

?>