<?php

require_once '../../include/api.php';
require_once '../../include/stream.php';
require_once '../../include/event.php';
require_once '../../include/broadcast.php';
require_once '../../include/tournament.php';
require_once '../../include/notification.php';
require_once '../../include/message.php';
require_once '../../include/datetime.php';
require_once '../../include/image.php';
require_once '../../include/scoring.php';
require_once '../../include/game.php';
require_once '../../include/seating.php';
require_once '../../include/geo.php';
require_once '../../include/names.php';

define('CURRENT_VERSION', 0);

define('PERMISSION_REFEREE', PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE); // managers included
define('PERMISSION_MANAGER', PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER);

class ApiPage extends OpsApiPageBase
{
	// Whether the request names the event at all - "name_id", or a name for any language that is not empty.
	private function request_has_name()
	{
		if ((int)get_optional_param('name_id', 0) > 0)
		{
			return true;
		}
		if (trim(get_optional_param('name', '')) != '')
		{
			return true;
		}
		$lang = LANG_NO;
		while (($lang = get_next_lang($lang)) != LANG_NO)
		{
			if (trim(get_optional_param('name_' . get_lang_code($lang), '')) != '')
			{
				return true;
			}
		}
		return false;
	}

	// The set of names of the event from the request: either "name_id" - the names of another event,
	// taken as they are, which is how an event is copied - or "name" for all languages with "name_xx"
	// for a language that has its own. Events do not need unique names, and an event gets the set
	// that already has exactly its names, so the events with one name share one set. Returns 0 when
	// the request has no name.
	//
	// A round of a tournament ($round_num >= 0) left with the name the forms offer for it - the name of
	// its number in the language of the page, and nothing for the other languages - gets the names of
	// its number in every language; see get_round_name_id().
	private function get_name_id($round_num = -1)
	{
		$name_id = (int)get_optional_param('name_id', 0);
		if ($name_id > 0)
		{
			// Locked: the garbage collector must not delete it before the event refers to it.
			if (Names::lock_existing($name_id))
			{
				return $name_id;
			}
			// The form read the set some time ago, and it may be gone since: the event it came from was
			// renamed, and the garbage collector deleted the set nothing used any more (names_task). The
			// forms send the names themselves with it, and the event gets the set of these.
			if (!isset($_REQUEST['name']))
			{
				throw new Exc(get_label('Unknown [0]', get_label('event name')));
			}
		}
		
		if ($round_num >= 0 && isset($_REQUEST['name']) && trim($_REQUEST['name']) == get_round_name($round_num))
		{
			$own_names = false;
			$lang = LANG_NO;
			while (($lang = get_next_lang($lang)) != LANG_NO)
			{
				if (!empty($_REQUEST['name_' . get_lang_code($lang)]))
				{
					$own_names = true;
				}
			}
			if (!$own_names)
			{
				return get_round_name_id($round_num);
			}
		}

		$names = new Names(0, get_label('event name'), NULL, 0, NULL, 'name', false);
		if (count($names->names) > 0 && $names->names[0]->name == '')
		{
			throw new Exc(get_label('Please enter [0].', get_label('event name')));
		}
		return $names->get_id();
	}

	function get_address_id($club, $old_address_id)
	{
		$address_id = get_optional_param('address_id', -1);
		$timezone = $club->timezone;
		if ($address_id <= 0)
		{
			$address = get_optional_param('address', NULL);
			if ($address != NULL)
			{
				$city_id = get_optional_param('city_id', -1);
				if ($city_id <= 0)
				{
					$country_id = get_optional_param('country_id', NULL);
					if ($country_id <= 0)
					{
						$country = get_optional_param('country', NULL);
						if ($country != NULL)
						{
							$country_id = retrieve_country_id($country);
						}
						else
						{
							$country_id = $club->country_id;
						}
					}
					
					$city = get_optional_param('city', NULL);
					if ($city != NULL)
					{
						$city_id = retrieve_city_id($city, $country_id, $timezone);
					}
					else
					{
						$city_id = $club->city_id;
					}
				}
				
				list($timezone) = Db::record(get_label('city'), 'SELECT timezone FROM cities WHERE id = ?', $city_id);
				$sc_address = htmlspecialchars($address, ENT_QUOTES);
				check_address_name($sc_address, $club->id);
		
				Db::exec(
					get_label('address'), 
					'INSERT INTO addresses (name_id, club_id, address, map_url, city_id, flags) values (?, ?, ?, \'\', ?, 0)',
					Names::get_single_id($sc_address, get_label('Address name')), $club->id, $sc_address, $city_id);
				list ($address_id) = Db::record(get_label('address'), 'SELECT LAST_INSERT_ID()');
				
				$log_details = new stdClass();
				$log_details->name = $sc_address;
				$log_details->address = $sc_address;
				$log_details->city_id = $city_id;
				db_log(LOG_OBJECT_ADDRESS, 'created', $log_details, $address_id, $club->id);
		
				$warning = load_map_info($address_id, '../../' . ADDRESS_PICS_DIR);
				if ($warning != NULL)
				{
					echo '<p>' . $warning . '</p>';
				}
			}
			else
			{
				$address_id = $old_address_id;
			}
		}
		else if ($address_id != $old_address_id)
		{
			list($timezone) = Db::record(get_label('address'), 'SELECT c.timezone FROM addresses a JOIN cities c ON a.city_id = c.id WHERE a.id = ?', $address_id);
		}
		return array($address_id, $timezone);
	}
	
	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile;
		$tournament_id = get_optional_param('tournament_id', 0);
		$default_flags = EVENT_FLAG_ALL_CAN_REFEREE;
		if ($tournament_id <= 0)
		{
			$club_id = (int)get_required_param('club_id');
			$tournament_id = NULL;
			$round_num = 0;
			$tournament_start_time = $tournament_duration = 0;
			$is_round = false;
			// An event of its own is played where the players have their phones on them, so the
			// roles stay off the overlays unless somebody says otherwise. A tournament is the
			// other way round, which is why a round of one takes this from the tournament below.
			$default_flags |= EVENT_FLAG_HIDE_ROLES;
		}
		else
		{
			list($club_id, $tournament_flags, $tournament_start_time, $tournament_duration) = db::record(get_label('tournament'), 'SELECT club_id, flags, start_time, duration FROM tournaments WHERE id = ?', $tournament_id);
			// A long-term tournament has no rounds: what is being created for one is an event of
			// the club's ordinary day, which is an event and is spoken of as one.
			$is_round = ($tournament_flags & TOURNAMENT_FLAG_LONG_TERM) == 0;
			if (($tournament_flags & TOURNAMENT_FLAG_LONG_TERM) == 0)
			{
				$default_flags |= EVENT_MASK_HIDDEN;
			}
			if ($tournament_flags & TOURNAMENT_FLAG_HIDE_ROLES)
			{
				$default_flags |= EVENT_FLAG_HIDE_ROLES;
			}
			$round_num = (int)get_optional_param('round_num', 0);
		}
		
		$is_club_referee_creating = false;
		if (is_null($tournament_id))
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
			$is_club_referee_creating = !is_permitted(PERMISSION_CLUB_MANAGER, $club_id);
		}
		else
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		}
		if (isset($_profile->clubs[$club_id]))
		{
			$club = $_profile->clubs[$club_id];
		}
		else
		{
			$club = new stdClass();
			list($club->id, $club->timezone, $club->country_id, $club->city_id, $club->rules_code, $club->scoring_id, $club->fee, $club->currency_id) = 
				Db::record(get_label('club'), 'SELECT c.id, ct.timezone, ct.id, ct.country_id, c.rules, c.scoring_id, c.fee, c.currency_id FROM clubs c JOIN cities ct ON ct.id = c.city_id WHERE c.id = ?', $club_id);
		}
		
		if (is_sanctioned($club->city_id))
		{
			throw new Exc(get_label('Due to international sanctions against Russia, the creation of [0] in this country is currently unavailable.', get_label('events')));
		}
		
		$start = get_optional_param('start', time());
		$duration = (int)get_required_param('duration');
		if (!is_event_duration_allowed($duration))
		{
			throw new Exc(event_too_long_message($is_round));
		}
		$fee = (int)get_optional_param('fee', $club->fee);
		if (!is_null($fee) && $fee < 0)
		{
			$fee = NULL;
		}
		$currency_id = get_optional_param('currency_id', $club->currency_id);
		if (!is_null($currency_id) && $currency_id <= 0)
		{
			$currency_id = NULL;
		}
		$rules_code = get_optional_param('rules_code', $club->rules_code);
		$scoring_id = (int)get_optional_param('scoring_id', $club->scoring_id);
		$scoring_version = (int)get_optional_param('scoring_version', -1);
		$scoring_options = get_optional_param('scoring_options', '{}');
		$notes = get_optional_param('notes', '');
		
		$flags = (int)get_optional_param('flags', $default_flags);
		$flags = ($flags & EVENT_EDITABLE_MASK) + ($default_flags & ~EVENT_EDITABLE_MASK);
		if (!is_permitted(PERMISSION_ADMIN))
		{
			$flags &= ~EVENT_ADMIN_EDITABLE_MASK;
		}
		
		$langs = get_optional_param('langs', 0);
		if (($langs & LANG_ALL) == 0)
		{
			throw new Exc(get_label('No languages specified.'));
		}
		
		Db::begin();
		// An event given no name is named "Games on [date]" - each of several made at once after its own
		// day, so its set is made where the event is (see default_event_name_id()). A round given none
		// is named after its number.
		$default_name = !$this->request_has_name() && !$is_round;
		if ($default_name)
		{
			$name_id = 0;
		}
		else if (!$this->request_has_name())
		{
			$name_id = get_round_name_id((int)$round_num);
		}
		else
		{
			$name_id = $this->get_name_id(is_null($tournament_id) ? -1 : (int)$round_num);
			if ($name_id <= 0)
			{
				throw new Exc(get_label('Please enter [0].', get_label('event name')));
			}
		}

		if (!is_null($tournament_id))
		{
			// A round plays by the rules of its tournament and is scored by its scoring. The
			// options of that scoring come from the tournament as well unless the caller names
			// its own - the forms do not, since a round is set up on its preparation page.
			$tournament_options = NULL;
			list ($scoring_id, $scoring_version, $rules_code, $tournament_options) = Db::record(get_label('tournament'), 'SELECT scoring_id, scoring_version, rules, scoring_options FROM tournaments WHERE id = ?', $tournament_id);
			if (!isset($_REQUEST['scoring_options']) && !empty($tournament_options))
			{
				$scoring_options = $tournament_options;
			}
		}
		else if ($scoring_version < 0)
		{
			list ($scoring_version) = Db::record(get_label('scoring'), 'SELECT version FROM scoring_versions WHERE scoring_id = ? ORDER BY version DESC LIMIT 1', $scoring_id);
		}
		$rules_code = check_rules_code($rules_code);
		
		list($address_id, $timezone) = $this->get_address_id($club, -1);
		if ($address_id <= 0)
		{
			throw new Exc(get_label('Please enter [0]', get_label('address')));
		}
		if (get_optional_param('default_address', 0))
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
			set_club_default_address($club_id, $address_id);
		}

		$log_details = new stdClass();
		if (!is_null($tournament_id))
		{
			$log_details->tournament_id = $tournament_id;
		}
		if (!$default_name)
		{
			$names = new Names($name_id, get_label('event name'));
			$log_details->name = $names->to_string();
			$log_details->name_id = $name_id;
		}
		if (!is_null($fee) && !is_null($currency_id))
		{
			$log_details->fee = (int)$fee;
			$log_details->currency_id = (int)$currency_id;
		}
		$log_details->address_id = $address_id;
		$log_details->duration = $duration;
		$log_details->flags = $flags;
		$log_details->langs = $langs;
		$log_details->rules_code = $rules_code;
		$log_details->scoring_id = $scoring_id;
		$log_details->scoring_version = $scoring_version;
		$log_details->scoring_options = $scoring_options;
		
		$event_ids = array();
		$start_datetime = get_datetime($start, $timezone);
		if (isset($_REQUEST['weekdays']))
		{
			$weekdays = (int)$_REQUEST['weekdays'];
			if (($weekdays & WEEK_FLAG_ALL) == 0)
			{
				throw new Exc(get_label('Please enter at least one weekday.'));
			}
			
			$event_ids = array();
			$end = get_required_param('end');
			$end_datetime = get_datetime($end, $timezone);
			$interval = new DateInterval('P1D');
			$weekday = (1 << $start_datetime->format('w'));
			while ($start_datetime->getTimestamp() < $end_datetime->getTimestamp())
			{
				if (
					($weekdays & $weekday) != 0 && (
					$tournament_start_time <= 0 || (
					$start_datetime->getTimestamp() >= $tournament_start_time && 
					$start_datetime->getTimestamp() + $duration <= $tournament_start_time + $tournament_duration)))
				{
					if ($default_name)
					{
						$name_id = default_event_name_id($start_datetime->getTimestamp(), $timezone);
						$names = new Names($name_id, get_label('event name'));
						$log_details->name = $names->to_string();
						$log_details->name_id = $name_id;
					}
					Db::exec(
						get_label('event'),
						'INSERT INTO events (name_id, fee, currency_id, address_id, club_id, start_time, notes, duration, flags, languages, rules, scoring_id, scoring_version, scoring_options, tournament_id, round) ' .
						'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
						$name_id, $fee, $currency_id, $address_id, $club_id, $start_datetime->getTimestamp(),
						$notes, $duration, $flags, $langs, $rules_code, 
						$scoring_id, $scoring_version, $scoring_options, $tournament_id, $round_num);
					list ($event_id) = Db::record(get_label('event'), 'SELECT LAST_INSERT_ID()');
					
					$log_details->start = $start_datetime->format('d/m/y H:i');
					db_log(LOG_OBJECT_EVENT, 'created', $log_details, $event_id, $club_id);
					
					$event_ids[] = $event_id;
					
					if ($is_club_referee_creating)
					{
						// Club moderator who is creating the event should have management permissions for the event
						Db::exec(
							get_label('registration'), 
							'INSERT INTO event_regs (event_id, user_id, flags) VALUES (?, ?, ?)',
							$event_id, $_profile->user_id, USER_PERM_MANAGER);
					}
				}
				$start_datetime->add($interval);
				$weekday <<= 1;
				if ($weekday > WEEK_FLAG_ALL)
				{
					$weekday = 1;
				}
			}
			
			if (count($event_ids) == 0)
			{
				throw new Exc(get_label('No events found between [0] and [1].', $start, $end));
			}
		}
		else
		{
			$start_time = $start_datetime->getTimestamp();
			if ($tournament_start_time > 0)
			{
				$start_time = min($start_time, $tournament_start_time + $tournament_duration - $duration);
				$start_time = max($start_time, $tournament_start_time);
				$duration = min($duration, $tournament_start_time + $tournament_duration - $start_time);
			}
			if ($default_name)
			{
				$name_id = default_event_name_id($start_time, $timezone);
				$names = new Names($name_id, get_label('event name'));
				$log_details->name = $names->to_string();
				$log_details->name_id = $name_id;
			}

			Db::exec(
				get_label('event'), 
				'INSERT INTO events (name_id, fee, currency_id, address_id, club_id, start_time, notes, duration, flags, languages, rules, scoring_id, scoring_version, scoring_options, tournament_id, round) ' .
				'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
				$name_id, $fee, $currency_id, $address_id, $club_id, $start_time, 
				$notes, $duration, $flags, $langs, $rules_code, 
				$scoring_id, $scoring_version, $scoring_options, $tournament_id, $round_num);
			list ($event_id) = Db::record(get_label('event'), 'SELECT LAST_INSERT_ID()');
			
			$log_details->start = $start;
			db_log(LOG_OBJECT_EVENT, 'created', $log_details, $event_id, $club_id);
			
			$event_ids[] = $event_id;
			
			if ($is_club_referee_creating)
			{
				// Club moderator who is creating the event should have management permissions for the event
				Db::exec(
					get_label('registration'), 
					'INSERT INTO event_regs (event_id, user_id, flags) VALUES (?, ?, ?)',
					$event_id, $_profile->user_id, USER_PERM_MANAGER);
			}
		}
		
		Db::commit();
		
		$this->response['events'] = $event_ids;
		$this->response['mailing'] = EVENT_EMAIL_INVITE;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, 'Create event. An event sent with no name (no <q>name</q>, <q>name_xx</q> or <q>name_id</q>) is named <q>Games on [date]</q> in every language - each of the events made by <q>weekdays</q> after its own date; a tournament round sent with no name is named after its number.');
		$help->request_param('club_id', 'Club id.', 'tournament_id must be set.');
		$help->request_param('tournament_id', 'Tournament id. When set the event becomes a tournament round.', 'club_id must be set.');
		$help->request_param('round_num', 'Round number: 0 for main round; 1 - final; 2 - semi-final; 3 - quoter-final; etc.', 'tournament_id must be set.');
		Names::help($help, 'Event', false);
		$help->request_param('name_id', 'The names of another event, taken as they are instead of <q>name</q> - to copy an event. If the set is gone (an unused set is deleted by the garbage collector), <q>name</q> is used when it is sent.', '<q>name</q> is used.');
		$help->request_param('month', 'Month of the event.');
		$help->request_param('day', 'Day of the month of the event.');
		$help->request_param('year', 'Year of the event.');
		$help->request_param('hour', 'Hour when the event starts.');
		$help->request_param('minute', 'Minute when the event starts.');
		$help->request_param('duration', 'Event duration in seconds.');
		$help->request_param('fee', 'Admission rate. Send -1 if unknown.', 'club fee is used.');
		$help->request_param('currency_id', 'Currency id for the admission rate. Send -1 if unknown.', 'club currency is used.');
		$help->request_param('rules_code', 'Rules for this event.', 'default club rules are used.');
		$help->request_param('scoring_id', 'Scoring id for this event.', 'default club scoring system is used.');
		$help->request_param('scoring_version', 'Scoring version for this event.', 'the latest version of the system identified by scoring_id is used.');
		api_scoring_options_help($help->request_param('scoring_options', 'Scoring options for this event.', 'null is used. All values are assumed to be default.'));
		$help->request_param('notes', 'Event notes. Just a text.', 'empty.');
		$help->request_param('flags', 'Bit combination of the next flags.
				<ol>
					<li value="1">the event should not be shown in the list of upcoming events on the site.</li>
					<li value="2">the event should not be shown in the list of past events on the site.</li>
					<li value="4">all registered users can moderate games.</li>
				</ol>', '4.');
		$help->request_param('langs', 'Languages on this event. A bit combination of language ids.' . valid_langs_help(), 'all club languages are used.');
		$help->request_param('address_id', 'Address id of the event.', '<q>address</q>, <q>city</q>, and <q>country</q> are used to create new address.');
		$help->request_param('address', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the address line to create.', '<q>address_id</q> must be set');
		$help->request_param('country', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the country name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a country with this name, new country is created.', '<q>address_id</q> must be set');
		$help->request_param('city', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the city name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a city with this name, new city is created.', '<q>address_id</q> must be set');
		$help->request_param('default_address', '1 to make the address of the event - the one given in <q>address_id</q>, or the new one - the default address of the club, which the forms of new events and tournaments offer first. Only for the managers and the referees of the club.', 'the default address of the club remains the same.');
		$help->request_param('weekdays', 'When set, multiple events are created. This is a bit combination of weekdays. When it is set, <?php echo PRODUCT_NAME; ?> creates events between the start date and end date at all weekdays that are set. The flags are:
				<ol>
					<li value="1">Sunday</li>
					<li value="2">Monday</li>
					<li value="4">Tuesday</li>
					<li value="8">Wednesday</li>
					<li value="16">Thursday</li>
					<li value="32">Friday</li>
					<li value="64">Saturday</li>
				</ol>', 'single event is created.');
		$help->request_param('to_month', 'When creating multiple events (<q>weekdays</q> is set) this is the month of the end date.', '<q>weekdays</q> must also be not set');
		$help->request_param('to_day', 'When creating multiple events (<q>weekdays</q> is set) this is the day of the month of the end date.', '<q>weekdays</q> must also be not set');
		$help->request_param('to_year', 'When creating multiple events (<q>weekdays</q> is set) this is the year of the end date.', '<q>weekdays</q> must also be not set');
		$help->response_param('events', 'Array of ids of the newly created events.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		global $_profile, $_lang;
		$event_id = (int)get_required_param('event_id');
		
		Db::begin();
		list($club_id, $old_name_id, $old_tournament_id, $old_start_timestamp, $old_duration, $old_address_id, $old_fee, $old_currency_id, $old_rules_code, $old_scoring_id, $old_scoring_version, $old_scoring_options, $old_langs, $old_notes, $old_flags, $timezone, $old_round_num, $old_players, $old_tables, $old_games) =
			Db::record(get_label('event'),
				'SELECT e.club_id, e.name_id, e.tournament_id, e.start_time, e.duration, e.address_id, e.fee, e.currency_id, e.rules, e.scoring_id, e.scoring_version, e.scoring_options, e.languages, e.notes, e.flags, c.timezone, e.round, e.players, e.tables, e.games ' .
				'FROM events e ' .
				'JOIN addresses a ON a.id = e.address_id ' .
				'JOIN cities c ON c.id = a.city_id ' .
				'WHERE e.id = ?', $event_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $old_tournament_id);
		if (isset($_profile->clubs[$club_id]))
		{
			$club = $_profile->clubs[$club_id];
		}
		else
		{
			$club = new stdClass();
			list($club->id, $club->timezone, $club->country_id, $club->city_id) = 
				Db::record(get_label('club'), 
					'SELECT c.id, ct.timezone, crn.name, ctn.name, c.rules, nc.name, c.langs FROM clubs c ' .
					'JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0 ' .
					'JOIN cities ct ON ct.id = c.city_id ' .
					'JOIN countries cr ON cr.id = ct.country_id ' .
					'JOIN names ctn ON ctn.id = ct.name_id AND (ctn.langs & '.$_lang.') <> 0 ' .
					'JOIN names crn ON crn.id = cr.name_id AND (crn.langs & '.$_lang.') <> 0 ' .
					'WHERE c.id = ?', $club_id);
		}

		$tournament_id = get_optional_param('tournament_id', $old_tournament_id);
		if ($tournament_id <= 0)
		{
			$tournament_id = NULL;
			$round_num = 0;
		}
		else
		{
			$round_num = get_optional_param('round_num', $old_round_num);
		}
		
		$name_id = $this->get_name_id(is_null($tournament_id) ? -1 : (int)$round_num);
		if ($name_id <= 0)
		{
			$name_id = $old_name_id;
		}
		
		$start = get_optional_param('start', $old_start_timestamp);
		$duration = (int)get_optional_param('duration', $old_duration);
		if (!is_event_duration_allowed($duration, (int)$old_duration))
		{
			throw new Exc(event_too_long_message(is_round_of_tournament($tournament_id)));
		}
		$fee = get_optional_param('fee', $old_fee);
		if (!is_null($fee) && $fee < 0)
		{
			$fee = NULL;
		}
		$currency_id = get_optional_param('currency_id', $old_currency_id);
		if (!is_null($currency_id) && $currency_id <= 0)
		{
			$currency_id = NULL;
		}
		$scoring_id = (int)get_optional_param('scoring_id', $old_scoring_id);
		$scoring_version = (int)get_optional_param('scoring_version', -1);
		$scoring_options = get_optional_param('scoring_options', $old_scoring_options);
		$notes = get_optional_param('notes', $old_notes);
		
		
		$rules_code = get_optional_param('rules_code', $old_rules_code);
		$rules_code = check_rules_code($rules_code);
		
		$update_flags = (int)get_optional_param('update_flags', 0);
		
		$flags = (int)get_optional_param('flags', $old_flags);
		// The settings of an event are no longer all on one form: the preparation page sets some
		// of the flags on its tabs, and the form the rest. Each says which ones it means, and the
		// others stay as they are.
		$flags_mask = (int)get_optional_param('flags_mask', EVENT_EDITABLE_MASK) & EVENT_EDITABLE_MASK;
		$flags = ($flags & $flags_mask) + ($old_flags & ~$flags_mask);
		if (!is_permitted(PERMISSION_ADMIN))
		{
			$flags = ($flags & ~EVENT_ADMIN_EDITABLE_MASK) + ($old_flags & EVENT_ADMIN_EDITABLE_MASK);
		}
		
		$langs = get_optional_param('langs', $old_langs);
		if (($langs & LANG_ALL) == 0)
		{
			throw new Exc(get_label('No languages specified.'));
		}
		
		$old_timezone = $timezone;
		list($address_id, $timezone) = $this->get_address_id($club, $old_address_id);
		$start_datetime = get_datetime($start, $timezone);
		$start_timestamp = $start_datetime->getTimestamp();

		// An event named by default after its day is named after the new one when it is moved - unless
		// it is given another name now. The names are compared, not their ids: the form of the event sends
		// the names it shows, which may come back as another set holding the same names.
		if (format_date($start_timestamp, $timezone, false, LANG_ENGLISH) != format_date($old_start_timestamp, $old_timezone, false, LANG_ENGLISH) &&
			is_default_event_name($name_id, $old_start_timestamp, $old_timezone))
		{
			$name_id = default_event_name_id($start_timestamp, $timezone);
		}

		if ($tournament_id != $old_tournament_id)
		{
			// The games being played keep the tournament they were started in, in their json, and go
			// there when they are over: moved now, the event would leave them behind. The test game of
			// a table does not count - it leaves nothing behind (see GAME_NUM_TEST).
			list ($current_count) = Db::record(get_label('game'), 'SELECT COUNT(*) FROM current_games WHERE event_id = ? AND game_num <> ' . GAME_NUM_TEST, $event_id);
			if ($current_count > 0)
			{
				throw new Exc(get_label('The event has unfinished games. Its tournament can be changed once they are finished or canceled.'));
			}

			if (is_null($tournament_id))
			{
				// Make event visible if it was not
				$flags &= ~EVENT_MASK_HIDDEN;
				
				// Move the games of the event that are in its tournament out of it. A game of the event in
				// another tournament - one that takes single games, for instance - stays there.
				$query = new DbQuery('SELECT id, json FROM games WHERE event_id = ? AND tournament_id = ?', $event_id, $old_tournament_id);
				while ($row = $query->next())
				{
					list ($game_id, $game) = $row;
					$game = is_null($game) ? NULL : json_decode($game);
					if (!is_object($game))
					{
						Db::exec(get_label('game'), 'UPDATE games SET tournament_id = NULL WHERE id = ?', $game_id);
						continue;
					}
					if (isset($game->tournamentId))
					{
						unset($game->tournamentId);
					}
					Db::exec(get_label('game'), 'UPDATE games SET tournament_id = NULL, json = ? WHERE id = ?', json_encode($game), $game_id);
				}
			}
			else
			{
				list ($new_club_id, $scoring_id, $scoring_version, $rules_code, $tournament_flags, $tournament_start, $tournament_duration, $tournament_lat, $tournament_lon) = Db::record(get_label('tournament'), 
					'SELECT t.club_id, t.scoring_id, t.scoring_version, t.rules, t.flags, t.start_time, t.duration, a.lat, a.lon'.
					' FROM tournaments t'.
					' JOIN addresses a ON a.id = t.address_id'.
					' WHERE t.id = ?', $tournament_id);
				if ($new_club_id != $club_id)
				{
					// Currently there is no API for changing event club. However in the future such an API might exist.
					// Potentially moving event to a tournament of another club is a valid operation but there is no need for it now.
					throw new Exc(get_label('Event can not be moved to the tournament of another club.'));
				}
				check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $new_club_id, $tournament_id);

				// Add event registrations to tournament registrations
				$query = new DbQuery('SELECT e.user_id, e.flags, u.city_id, u.rating FROM event_regs e JOIN users u ON u.id = e.user_id WHERE e.event_id = ?', $event_id);
				while ($row = $query->next())
				{
					list($user_id, $user_flags, $user_city_id, $user_rating) = $row;
					$user_flags &= USER_PERM_MASK;
					// Note that we are loosing user custom picture here if exists. We can fix it in the future if it is a problem.
					Db::exec(get_label('registration'), 'INSERT IGNORE INTO tournament_regs (tournament_id, user_id, flags, city_id, rating) values (?, ?, ?, ?, ?)', $tournament_id, $user_id, $user_flags, $user_city_id, $user_rating);
				}
				update_tournament_stats($tournament_id, $tournament_lat, $tournament_lon, $tournament_flags);
				
				// if tournament is not a long term tournament, make the event hidden
				if (($tournament_flags & TOURNAMENT_FLAG_LONG_TERM) == 0)
				{
					$flags |= EVENT_MASK_HIDDEN;
				}
				else
				{
					$flags &= ~EVENT_MASK_HIDDEN;
				}
				
				// Move the games of the event that were in its old tournament - or in none, when it had none
				// - to the new one. A game of the event in another tournament stays there.
				if (is_null($old_tournament_id))
				{
					$query = new DbQuery('SELECT id, json FROM games WHERE event_id = ? AND tournament_id IS NULL', $event_id);
				}
				else
				{
					$query = new DbQuery('SELECT id, json FROM games WHERE event_id = ? AND tournament_id = ?', $event_id, $old_tournament_id);
				}
				while ($row = $query->next())
				{
					list ($game_id, $game) = $row;
					$game = is_null($game) ? NULL : json_decode($game);
					if (!is_object($game))
					{
						Db::exec(get_label('game'), 'UPDATE games SET tournament_id = ? WHERE id = ?', $tournament_id, $game_id);
						continue;
					}
					$game->tournamentId = (int)$tournament_id;
					Db::exec(get_label('game'), 'UPDATE games SET tournament_id = ?, json = ? WHERE id = ?', $tournament_id, json_encode($game), $game_id);
				}
			}

			// The tournament the event has left has to be worked out again without its games: its
			// standings, and the places complete_competitions.php gave in it. The new one is below; both
			// are asked again whether their rounds were played to their seating, as when a game of them
			// is saved - see Game::update().
			if (!is_null($old_tournament_id))
			{
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . (TOURNAMENT_FLAG_FINISHED | TOURNAMENT_FLAG_SEATING_EXTRACTED) . ') WHERE id = ?', $old_tournament_id);
				Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $old_tournament_id);
			}
			if (!is_null($tournament_id))
			{
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_SEATING_EXTRACTED . ') WHERE id = ?', $tournament_id);
			}

			// A game in a tournament makes its players rating players, so its players may have become
			// them earlier, or later, now that the games are in another one, or in none.
			refresh_rating_players(query_user_ids(new DbQuery('SELECT DISTINCT p.user_id FROM players p JOIN games g ON g.id = p.game_id WHERE g.event_id = ?', $event_id)));
		}

		// An event of a tournament lies within the dates of the tournament. Put into one, or moved in time
		// while in one, it stretches the tournament to hold it - as a round created for a tournament is fitted
		// into it (create_op() above), a tournament made shorter takes its rounds in (the change op of
		// api/ops/tournament.php), and an event going on longer takes its tournament along (keep_event_going()
		// in include/event.php). A tournament that now ends later is not finished any more.
		if (!is_null($tournament_id) && ($tournament_id != $old_tournament_id || $start_timestamp != $old_start_timestamp || $duration != $old_duration))
		{
			list ($tournament_start, $tournament_duration) = Db::record(get_label('tournament'), 'SELECT start_time, duration FROM tournaments WHERE id = ?', $tournament_id);
			$tournament_start = (int)$tournament_start;
			$tournament_end = $tournament_start + (int)$tournament_duration;
			$new_tournament_start = min($start_timestamp, $tournament_start);
			$new_tournament_end = max($start_timestamp + $duration, $tournament_end);
			if ($new_tournament_start != $tournament_start || $new_tournament_end != $tournament_end)
			{
				$finished_flag = $new_tournament_end > $tournament_end ? TOURNAMENT_FLAG_FINISHED : 0;
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET start_time = ?, duration = ?, flags = (flags & ~' . $finished_flag . ') WHERE id = ?',
					$new_tournament_start, $new_tournament_end - $new_tournament_start, $tournament_id);
				$log_details = new stdClass();
				$log_details->start = $new_tournament_start;
				$log_details->duration = $new_tournament_end - $new_tournament_start;
				$log_details->event_id = $event_id;
				db_log(LOG_OBJECT_TOURNAMENT, 'changed', $log_details, $tournament_id, $club_id);
			}
		}

		// Taken out of a tournament the event keeps the scoring it had - the tournament's - and the
		// version of it too: without this the version stayed -1, and the event could not be saved.
		if ($scoring_version <= 0)
		{
			if ($scoring_id != $old_scoring_id)
			{
				list ($scoring_version) = Db::record(get_label('scoring'), 'SELECT version FROM scoring_versions WHERE scoring_id = ? ORDER BY version DESC LIMIT 1', $scoring_id);
			}
			else
			{
				$scoring_version = $old_scoring_version;
			}
		}
		
		$players = (int)get_optional_param('players', $old_players);
		if ($players < 10)
		{ 
			$players = null;
		}

		$tables = (int)get_optional_param('tables', $old_tables);
		if ($tables < 1)
		{
			$tables = null;
		}

		$games = (int)get_optional_param('games', $old_games);
		if ($games < 1)
		{
			$games = null;
		}

		// reset EVENT_FLAG_FINISHED flag if needed
		if (
			$old_tournament_id != $tournament_id ||
			$old_round_num != $round_num ||
			$old_scoring_id != $scoring_id ||
			$old_scoring_options != $scoring_options ||
			$old_scoring_version != $scoring_version)
		{
			$flags &= ~EVENT_FLAG_FINISHED;
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM  event_scores_cache WHERE event_id = ?', $event_id);
			Db::exec(get_label('score'), 'DELETE FROM  tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}
		
		if ($rules_code != $old_rules_code)
		{
			if ($update_flags & UPDATE_FLAG_CLUB)
			{
				Db::exec(get_label('club'), 'UPDATE clubs SET rules = ? WHERE id = ?', $rules_code, $club_id);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $club_id);
				Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $club_id);
				if (isset($_profile->clubs[$club_id]))
				{
					$_profile->clubs[$club_id]->rules_code = $rules_code;
				}
			}
			if (($update_flags & UPDATE_FLAG_TOURNAMENT) != 0 && $tournament_id != null && $tournament_id > 0)
			{
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET rules = ? WHERE id = ?', $rules_code, $tournament_id);
				Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE tournament_id = ?', $rules_code, $tournament_id);
			}
		}
		
		Db::exec(
			get_label('event'),
			'UPDATE events SET ' .
				'name_id = ?, tournament_id = ?, fee = ?, currency_id = ?, rules = ?, scoring_id = ?, scoring_version = ?, scoring_options = ?, ' .
				'address_id = ?, start_time = ?, notes = ?, duration = ?, flags = ?, ' .
				'languages = ?, round = ?, players = ?, tables = ?, games = ? WHERE id = ?',
			$name_id, $tournament_id, $fee, $currency_id, $rules_code, $scoring_id, $scoring_version, $scoring_options,
			$address_id, $start_timestamp, $notes, $duration, $flags,
			$langs, $round_num, $players, $tables, $games, $event_id);

		// Taken before anything else queries, because affected_rows() reports the last statement
		// and the seating clean-up below runs statements of its own.
		$event_changed = Db::affected_rows();

		// Whether the roles are shown is this event's default, and what a stream sends is read
		// off the table, so the tables are written here rather than left to consult the event
		// afterwards - see STREAM_FLAG_HIDE_ROLES and stream_set_table_roles(). A round keeps
		// its settings on its tournament, so this reaches every table of it; that is what
		// turning the answer over at a round has always meant.
		if (($flags & EVENT_FLAG_HIDE_ROLES) != ($old_flags & EVENT_FLAG_HIDE_ROLES))
		{
			stream_set_table_roles(stream_owner($tournament_id, $event_id), ($flags & EVENT_FLAG_HIDE_ROLES) != 0);
		}

		// Editing the round's numbers leaves any seating it has describing the old ones - a
		// seating for fifteen has nowhere to put a sixteenth player, and every page that reads
		// misc takes it at its word. Same reasoning as in tournament.php's set_scheme.
		clear_event_seating_on_scheme_change($event_id,
			array($old_players, $old_tables, $old_games), array($players, $tables, $games));

		if ($event_changed > 0)
		{
			list ($addr_name, $timezone) = Db::record(get_label('address'), 'SELECT na.name, c.timezone FROM addresses a JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0 JOIN cities c ON c.id = a.city_id WHERE a.id = ?', $address_id);
			$log_details = new stdClass();
			if ($name_id != $old_name_id)
			{
				$names = new Names($name_id, get_label('event name'));
				$log_details->name = $names->to_string();
				$log_details->name_id = $name_id;
			}
			if ($tournament_id != $old_tournament_id)
			{
				$log_details->tournament_id = $tournament_id;
			}
			if ($round_num != $old_round_num)
			{
				$log_details->round_num = $round_num;
			}
			if ($fee != $old_fee)
			{
				$log_details->fee = $fee;
			}
			if ($currency_id != $old_currency_id)
			{
				$log_details->currency_id = $currency_id;
			}
			if ($address_id != $old_address_id)
			{
				$log_details->address_id = $address_id;
			}
			if ($start_timestamp != $old_start_timestamp)
			{
				$log_details->start_timestamp = $start_timestamp;
			}
			if ($duration != $old_duration)
			{
				$log_details->duration = $duration;
			}
			if ($flags != $old_flags)
			{
				$log_details->flags = $flags;
			}
			if ($langs != $old_langs)
			{
				$log_details->langs = $langs;
			}
			if ($rules_code != $old_rules_code)
			{
				$log_details->rules_code = $rules_code;
			}
			if ($scoring_id != $old_scoring_id || $scoring_version != $old_scoring_version)
			{
				$log_details->scoring_id = $scoring_id;
				$log_details->scoring_version = $scoring_version;
			}
			if ($scoring_options != $old_scoring_options)
			{
				$log_details->scoring_options = $scoring_options;
			}
			db_log(LOG_OBJECT_EVENT, 'changed', $log_details, $event_id, $club_id);
		}
		Db::commit();
		
		if ($address_id != $old_address_id)
		{
			$this->response['mailing'] = EVENT_EMAIL_CHANGE_ADDRESS;
		}
		else if ($start_timestamp != $old_start_timestamp)
		{
			$this->response['mailing'] = EVENT_EMAIL_CHANGE_TIME;
		}
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, 'Edit event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('tournament_id', 'Tournament id. When set the event becomes a tournament round.', 'remains the same.');
		$help->request_param('round_num', 'Round number: 0 for main round; 1 - final; 2 - semi-final; 3 - quoter-final; etc.', 'remains the same.');
		Names::help($help, 'Event', true);
		$help->request_param('name_id', 'The names of another event, taken as they are instead of <q>name</q>. If the set is gone (an unused set is deleted by the garbage collector), <q>name</q> is used when it is sent.', '<q>name</q> is used.');
		$help->request_param('start', 'Event start time. It is either unix timestamp or datetime in the format "yyyy-mm-dd hh:00". Timezone of the address is used.', 'remains the same.');
		$help->request_param('duration', 'Event duration in seconds.', 'remains the same.');
		$help->request_param('fee', 'Admission rate.', 'remains the same.');
		$help->request_param('currency_id', 'Currency for admission rate. If fee is unknown send null here.', 'remains the same.');
		$help->request_param('rules_code', 'Rules for this event.', 'remain the same.');
		$help->request_param('scoring_id', 'Scoring id for this event.', 'remain the same.');
		$help->request_param('scoring_version', 'Scoring version for this event.', 'remain the same, or set to the latest for current scoring if scoring_id is changed.');
		api_scoring_options_help($help->request_param('scoring_options', 'Scoring options for this event.', 'remain the same.'));
		$help->request_param('notes', 'Event notes. Just a text.', 'empty.', 'remain the same.');
		$help->request_param('flags', 'Bit combination of the next flags.
				<ol>
					<li value="1">the event should not be shown in the list of upcoming events on the site.</li>
					<li value="2">the event should not be shown in the list of past events on the site.</li>
					<li value="4">all registered users can moderate games.</li>
				</0l>', 'remain the same.');
		$help->request_param('flags_mask', 'Which of the flags the flags parameter sets. The others remain the same.', 'all of the flags that can be edited.');
		$help->request_param('langs', 'Languages on this event. A bit combination of language ids.' . valid_langs_help(), 'remain the same.');
		$help->request_param('address_id', 'Address id of the event.', '<q>address</q> is used to create new address.');
		$help->request_param('address', 'When <q>address_id</q> is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the address line to create.', 'address remains the same');
		$help->request_param('country_id', 'When <q>address_id<q> is not set, and <q>address</q> is set - this is the country id for the new address.', '<q>country</q> parameter is used to create new country for the address.');
		$help->request_param('country', 'When <q>address_id</q> is not set, and <q>address</q> is set, and <q>country_id</q> is not set - this is the country name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a country with this name, new country is created.', 'club country is used for the new address.');
		$help->request_param('city_id', 'When <q>address_id<q> is not set, and <q>address</q> is set - this is the city id for the new address.', '<q>city</q> parameter is used to create new city for the address.');
		$help->request_param('city', 'When <q>address_id</q> is not set, and <q>address</q> is set, and <q>city_id</q> is not set - this is the city name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a city with this name, new city is created.', 'club city is used for the new address.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// attend
	//-------------------------------------------------------------------------------------------------------
	function attend_op()
	{
		global $_profile, $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$user_id = get_optional_param('user_id', $_profile->user_id);
		list($user_name, $city_name) = Db::record(get_label('user'), 
			'SELECT nu.name, nc.name FROM users u '.
			' JOIN cities c ON c.id = u.city_id'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE u.id = ?', $user_id);
		
		if ($event_id > 0)
		{
			check_permissions(PERMISSION_USER);
			list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
			// Put down by somebody else, and only a referee or a manager may do that. Put down
			// by themselves, and the tournament hears about it as an application rather than
			// as a registration - see register_event_user_in_tournament().
			$by_hand = ($user_id != $_profile->user_id);
			if ($by_hand)
			{
				check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
			}
			
			$odds = min(max((int)get_optional_param('odds', 100), 0), 100);
			$late = (int)get_optional_param('late', 0);
			$friends = (int)get_optional_param('friends', 0);
			$nickname = get_optional_param('nickname', '');
			if (empty($nickname))
			{
				$nickname = $user_name;
			}
			
			Db::begin();
			Db::exec(get_label('registration'), 'DELETE FROM event_regs WHERE event_id = ? AND user_id = ?', $event_id, $user_id);
			Db::exec(get_label('registration'), 
				'INSERT INTO event_regs (event_id, user_id, coming_odds, people_with_me, late, nickname) VALUES (?, ?, ?, ?, ?, ?)',
				$event_id, $user_id, $odds, $friends, $late, $nickname);
			register_event_user_in_tournament($tournament_id, $user_id, $club_id, 0, $by_hand);
			Db::commit();
			
			$this->response['regs'] = get_event_reg_array($event_id);
		}
		else
		{
			// demo game
			if (!isset($_SESSION['demogame']))
			{
				throw new Exc(get_label('Unknown [0]', get_label('event')));
			}
			$data = $_SESSION['demogame'];
			
			$not_exists = true;
			$no_city = true;
			foreach ($data->regs as $r)
			{
				if ($r->id == $user_id)
				{
					$not_exists = false;
					break;
				}
				if ($no_city && $r->name == $user_name)
				{
					$user_name = $user_name . ' (' . $city_name . ')'; 
					$no_city = false;
				}
			}
			
			if ($not_exists)
			{
				$r = new stdClass();
				$r->id = (int)$user_id;
				$r->name = $user_name;
				$data->regs[] = $r;
				usort($data->regs, function($a, $b) { return strcmp($a->name, $b->name); });
			}
			$this->response['regs'] = $data->regs;
		}
		$this->response['user_id'] = $user_id;
	}
	
	function attend_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Tell the system about the plans to attend the upcoming event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('user_id', 'User id.');
		$help->request_param('odds', 'The odds of coming. An integer from 0 to 100. Sending 0 means that current user is not planning to attend the event. If odds are 100, the user gets registered for the event.', '100% is used.');
		$help->request_param('late', 'I current user can not be in time, this is how much late will they be in munutes.', 'user is assumed to be in time.');
		$help->request_param('friends', 'How many friends are coming with the current user.', '0 is used.');
		$help->request_param('nickname', 'Nickname for the event. If it is set and not empty, the user is registered for the event even if the odds are not 100%.', 'nickname is the same as user name.');
		
		$help->response_param('user_id', 'Id of the newly registered user.');
		$param = $help->response_param('regs', 'Array containing players registered for the event.');
		$param->response_param('id', 'User id');
		$param->response_param('name', 'Player name');
		$param->response_param('flags', 'Permission bit-flags: 1 - player; 2 - referee; 4 - manager.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// new_player_attend
	//-------------------------------------------------------------------------------------------------------
	function new_player_attend_op()
	{
		global $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$name = get_required_param('name');
		$email = get_required_param('email');

		if ($event_id > 0)
		{
			list($club_id, $tournament_id, $city_id) = Db::record(get_label('event'), 'SELECT e.club_id, e.tournament_id, c.city_id FROM events e JOIN clubs c ON c.id = e.club_id WHERE e.id = ?', $event_id);
			check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);

			Db::begin();
			$names = new Names(-1, get_label('user name'), 'users', 0, new SQL(' AND o.city_id = ?', $city_id), $name);
			$user_id = create_user($names, $email, $club_id, $city_id);
			Db::exec(get_label('registration'), 
				'INSERT INTO event_regs (event_id, user_id, nickname) VALUES (?, ?, ?)',
				$event_id, $user_id, $name);
			register_event_user_in_tournament($tournament_id, $user_id, $club_id, 0, true);
			Db::commit();
				
			$this->response['user_id'] = $user_id;
			$this->response['regs'] = get_event_reg_array($event_id);
		}
		else
		{
			// demo game
			if (!isset($_SESSION['demogame']))
			{
				throw new Exc(get_label('Unknown [0]', get_label('event')));
			}
			$data = $_SESSION['demogame'];
			
			$user_id = 0;
			foreach ($data->regs as $r)
			{
				$user_id = min($r->id, $user_id);
				if ($r->name == $name)
				{
					throw new Exc(get_label('[0] "[1]" is already used. Please try another one.', get_label('User name'), $name));
				}
			}
			--$user_id;

			$r = new stdClass();
			$r->id = (int)$user_id;
			$r->name = $name;
			$data->regs[] = $r;
			usort($data->regs, function($a, $b) { return strcmp($a->name, $b->name); });
			
			$this->response['user_id'] = $user_id;
			$this->response['regs'] = $data->regs;
		}
	}
	
	function new_player_attend_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Create player and register them for an event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('name', 'User name.');
		$help->request_param('email', 'User email.');
		
		$help->response_param('user_id', 'Id of the newly created and registered user.');
		$param = $help->response_param('regs', 'Array containing players registered for the event.');
		$param->response_param('id', 'User id');
		$param->response_param('name', 'Player name');
		$param->response_param('flags', 'Permission bit-flags: 1 - player; 2 - referee; 4 - manager.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// finish
	//-------------------------------------------------------------------------------------------------------
	// Ending a game day before its time. There is no op to extend one: the games do it, see
	// keep_event_going() in include/event.php - and a game started after this one takes it up again.
	function finish_op()
	{
		$event_id = (int)get_required_param('event_id');
		Db::begin();
		list ($club_id, $tournament_id, $start_time, $duration) = Db::record(get_label('event'), 'SELECT club_id, tournament_id, start_time, duration FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);

		$new_duration = time() - (int)$start_time;
		if ($new_duration < 0)
		{
			throw new Exc(get_label('The event has not started yet.'));
		}
		if ($new_duration < (int)$duration)
		{
			Db::exec(get_label('event'), 'UPDATE events SET duration = ? WHERE id = ?', $new_duration, $event_id);
			$log_details = new stdClass();
			$log_details->duration = $new_duration;
			$log_details->was = (int)$duration;
			db_log(LOG_OBJECT_EVENT, 'finished', $log_details, $event_id, $club_id);
		}
		Db::commit();
	}

	function finish_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Finish the event now. An event that is over already is left as it is. An event goes on by itself when a game is played in it: a new game can be started within ' . (EVENT_ALIVE_TIME / 3600) . ' hours after the end.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// start_now
	//-------------------------------------------------------------------------------------------------------
	// The referee starting a game day early, from the game - which offers a game day an hour before it starts
	// (EVENT_SOON_TIME, see select_event() in game.php). Its beginning is moved to now and its end stays
	// where it was; so does the beginning of its tournament if the tournament has not started yet either,
	// or the game day would begin before its tournament. A game day that has started already is left as
	// it is: the moderator may have pressed when it was starting anyway.
	function start_now_op()
	{
		$event_id = (int)get_required_param('event_id');
		Db::begin();
		list ($club_id, $tournament_id, $start_time, $duration, $flags) = Db::record(get_label('event'), 'SELECT club_id, tournament_id, start_time, duration, flags FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);

		$now = time();
		$start_time = (int)$start_time;
		if ($start_time > $now)
		{
			if ($flags & EVENT_FLAG_CANCELED)
			{
				throw new Exc(get_label('The event is canceled. It can not be started.'));
			}
			if ($start_time > $now + EVENT_SOON_TIME)
			{
				throw new Exc(get_label('The event starts in more than an hour. It can not be started now.'));
			}

			Db::exec(get_label('event'), 'UPDATE events SET start_time = ?, duration = ? WHERE id = ?', $now, $start_time + (int)$duration - $now, $event_id);
			$log_details = new stdClass();
			$log_details->start = $now;
			$log_details->was = $start_time;
			db_log(LOG_OBJECT_EVENT, 'started early', $log_details, $event_id, $club_id);

			if (!is_null($tournament_id))
			{
				list ($tournament_start, $tournament_duration) = Db::record(get_label('tournament'), 'SELECT start_time, duration FROM tournaments WHERE id = ?', $tournament_id);
				$tournament_start = (int)$tournament_start;
				if ($tournament_start > $now)
				{
					Db::exec(get_label('tournament'), 'UPDATE tournaments SET start_time = ?, duration = ? WHERE id = ?', $now, $tournament_start + (int)$tournament_duration - $now, $tournament_id);
					$log_details = new stdClass();
					$log_details->start = $now;
					$log_details->was = $tournament_start;
					$log_details->event_id = $event_id;
					db_log(LOG_OBJECT_TOURNAMENT, 'started early', $log_details, $tournament_id, $club_id);
				}
			}
		}
		Db::commit();
	}

	function start_now_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Start the event now, when it starts within an hour. Its beginning is moved to now, its end stays. If its tournament has not started yet, the tournament is started now too. An event that has started already is left as it is.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// cancel
	//-------------------------------------------------------------------------------------------------------
	function cancel_op()
	{
		$event_id = (int)get_required_param('event_id');
		Db::begin();
		list ($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('event'), 'UPDATE events SET flags = ((flags | ' . EVENT_FLAG_CANCELED . ') & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_EVENT, 'canceled', NULL, $event_id, $club_id);
		}
		
		$query = new DbQuery('SELECT id FROM event_mailings WHERE event_id = ? AND status = ?', $event_id, MAILING_WAITING);
		while ($row = $query->next())
		{
			list ($mailing_id) = $row;
			Db::exec(get_label('mailing'), 'DELETE FROM event_mailings WHERE id = ?', $mailing_id);
			if (Db::affected_rows() > 0)
			{
				db_log(LOG_OBJECT_EVENT_MAILINGS, 'deleted', NULL, $mailing_id, $club_id);
			}
		}
		Db::commit();
	}
	
	function cancel_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, 'Cancel event.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// restore
	//-------------------------------------------------------------------------------------------------------
	function restore_op()
	{
		$event_id = (int)get_required_param('event_id');

		Db::begin();
		list ($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . (EVENT_FLAG_CANCELED | EVENT_FLAG_FINISHED) . ') WHERE id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			list($club_id) = Db::record(get_label('event'), 'SELECT club_id FROM events WHERE id = ?', $event_id);
			db_log(LOG_OBJECT_EVENT, 'restored', NULL, $event_id, $club_id);
		}
		
		$query = new DbQuery('SELECT id FROM event_mailings WHERE event_id = ? AND status = ? AND type = ?', $event_id, MAILING_WAITING, EVENT_EMAIL_CANCEL);
		while ($row = $query->next())
		{
			list ($mailing_id) = $row;
			Db::exec(get_label('mailing'), 'DELETE FROM event_mailings WHERE id = ?', $mailing_id);
			if (Db::affected_rows() > 0)
			{
				db_log(LOG_OBJECT_EVENT_MAILINGS, 'deleted', NULL, $mailing_id, $club_id);
			}
		}
		Db::commit();
	}
	
	function restore_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, 'Restore canceled event.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		$event_id = (int)get_required_param('event_id');
		$log_details = new stdClass();
		$prev_game_id = NULL;
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
		list($games_count) = Db::record(get_label('game'), 'SELECT count(*) FROM games WHERE event_id = ?', $event_id);
		if ($games_count > 0)
		{
			if (!is_permitted(PERMISSION_CLUB_MANAGER, $club_id))
			{
				throw new Exc(get_label('[0] games were played in this event. Only club managers can delete it.', $games_count));
			}
			
			$query = new DbQuery('SELECT id, end_time FROM games WHERE event_id = ? AND (flags & '.GAME_FLAG_RATING.') <> 0 ORDER BY end_time, id LIMIT 1', $event_id);
			if ($row = $query->next())
			{
				list($game_id, $end_time) = $row;
				
				$prev_game_id = NULL;
				$query = new DbQuery('SELECT id FROM games WHERE end_time < ? OR (end_time = ? AND id < ?) ORDER BY end_time DESC, id DESC', $end_time, $end_time, $game_id);
				if ($row = $query->next())
				{
					list($prev_game_id) = $row;
				}
				Game::rebuild_ratings($prev_game_id, $end_time);
				$log_details->rebuild_ratings = $prev_game_id;
			}
		}
		
		Db::exec(get_label('user'), 'DELETE FROM event_regs WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->event_regs = Db::affected_rows();
		}
		Db::exec(get_label('user'), 'DELETE FROM event_incomers WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->event_incomers = Db::affected_rows();
		}
		Db::exec(get_label('comment'), 'DELETE FROM event_comments WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->comments = Db::affected_rows();
		}
		Db::exec(get_label('points'), 'DELETE FROM event_extra_points WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->extra_points = Db::affected_rows();
		}
		Db::exec(get_label('mailing'), 'DELETE FROM event_mailings WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->mailings = Db::affected_rows();
		}
		Db::exec(get_label('place'), 'DELETE FROM event_places WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->places = Db::affected_rows();
		}
		Db::exec(get_label('album'), 'DELETE FROM photo_albums WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->photo_albums = Db::affected_rows();
		}
		Db::exec(get_label('video'), 'DELETE FROM videos WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->videos = Db::affected_rows();
		}
		Db::exec(get_label('game'), 'DELETE FROM current_games WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->current_games = Db::affected_rows();
		}
		// Its broadcasts, how its tables are streamed, and what was reported from its games: each holds
		// the game day by a foreign key, and a game day that had any could not be deleted.
		Db::exec(get_label('broadcast'), 'DELETE FROM event_broadcasts WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->broadcasts = Db::affected_rows();
		}
		Db::exec(get_label('broadcast'), 'DELETE FROM event_streams WHERE event_id = ?', $event_id);
		Db::exec(get_label('game'), 'DELETE FROM bug_reports WHERE event_id = ?', $event_id);
		
		Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET game_id = ? WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $prev_game_id, $event_id); // it also triggers rebuilding mr_bonus_stats
		Db::exec(get_label('player'), 'DELETE FROM dons WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('player'), 'DELETE FROM mafiosos WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('player'), 'DELETE FROM sheriffs WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		// The players of these games may stop being rating players without them - see refresh_rating_players().
		$rating_user_ids = query_user_ids(new DbQuery('SELECT DISTINCT user_id FROM players WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id));
		Db::exec(get_label('player'), 'DELETE FROM players WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('game'), 'DELETE FROM objections WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('game'), 'DELETE FROM mr_bonus_stats WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('comment'), 'DELETE FROM game_comments WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		Db::exec(get_label('game'), 'DELETE FROM mwt_games WHERE game_id IN (SELECT id FROM games WHERE event_id = ?)', $event_id);
		// The games themselves. This line had become a second copy of the one about mr_bonus_stats
		// above it, and a game day with games could not be deleted either.
		Db::exec(get_label('game'), 'DELETE FROM games WHERE event_id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->games = Db::affected_rows();
		}
		refresh_rating_players($rating_user_ids);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
		Db::exec(get_label('score'), 'DELETE FROM  tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		
		Db::exec(get_label('event'), 'DELETE FROM events WHERE id = ?', $event_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_EVENT, 'deleted', $log_details, $event_id, $club_id);
		}
		Db::commit();
	}
	
	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, 'Cancel event.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change_player
	//-------------------------------------------------------------------------------------------------------
	function change_player_op()
	{
		global $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$user_id = (int)get_required_param('user_id');
		$new_user_id = (int)get_optional_param('new_user_id', 0);
		$nickname = get_optional_param('nick', NULL);
		$changed = false;
		
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		if ($user_id == 0)
		{
			throw new Exc(get_label('Unknown [0]', get_label('player')));
		}
		
		Db::begin();
		if ($user_id < 0)
		{
			$incomer_id = -$user_id;
			if ($new_user_id > 0)
			{
				if ($nickname == NULL)
				{
					list($nickname) = Db::record(get_label('user'), 'SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $new_user_id);
				}
				
				Db::exec(get_label('registration'), 'INSERT INTO event_regs (event_id, user_id, nickname) VALUES (?, ?, ?)', $event_id, $new_user_id, $nickname);
				register_event_user_in_tournament($tournament_id, $new_user_id, $club_id, 0, true);
				$changed = $changed || Db::affected_rows() > 0;
				
				Db::exec(get_label('registration'), 'DELETE FROM event_incomers WHERE id = ?', $incomer_id);
				$changed = $changed || Db::affected_rows() > 0;
			}
			else 
			{
				$new_user_id = $user_id;
				if ($nickname != NULL)
				{
					Db::exec(get_label('registration'), 'UPDATE event_incomers SET name = ? WHERE id = ?', $nickname, $incomer_id);
					$changed = $changed || Db::affected_rows() > 0;
				}
			}
		}
		else if ($new_user_id <= 0)
		{
			if ($nickname == NULL)
			{
				list($nickname, $flags) = Db::record(get_label('user'), 'SELECT nu.name, u.flags FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE id = ?', $user_id);
			}
			else
			{
				list($flags) = Db::record(get_label('user'), 'SELECT flags FROM users WHERE id = ?', $user_id);
			}
				
			Db::exec(get_label('registration'), 'REPLACE INTO event_incomers (event_id, name, flags) VALUES (?, ?, ?)', $event_id, $nickname, $flags);
			list ($incomer_id) = Db::record(get_label('registration'), 'SELECT LAST_INSERT_ID()');
			$new_user_id = -$incomer_id;
			
			Db::exec(get_label('registration'), 'DELETE FROM event_regs WHERE event_id = ? AND user_id = ?', $event_id, $user_id);
			$changed = $changed || Db::affected_rows() > 0;
		}
		else if ($user_id != $new_user_id)
		{
			if ($nickname == NULL)
			{
				list($nickname) = Db::record(get_label('user'), 'SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $new_user_id);
			}
			Db::exec(get_label('registration'), 'UPDATE event_regs SET user_id = ?, nickname = ? WHERE user_id = ? AND event_id = ?', $new_user_id, $nickname, $user_id, $event_id);
			$changed = $changed || Db::affected_rows() > 0;
		}
		else if ($nickname != NULL)
		{
			Db::exec(get_label('registration'), 'UPDATE event_regs SET nickname = ? WHERE user_id = ? AND event_id = ?', $nickname, $user_id, $event_id);
			$changed = $changed || Db::affected_rows() > 0;
		}
		
		$query = new DbQuery('SELECT id, json, feature_flags FROM games WHERE event_id = ?', $event_id);
		while ($row = $query->next())
		{
			list ($game_id, $json, $feature_flags) = $row;
			$game = new Game($json, $feature_flags);
			if ($game->change_user($user_id, $new_user_id, $nickname))
			{
				$game->update();
				$changed = true;
			}
		}
		
		if ($changed)
		{
			$log_details = new stdClass();
			$log_details->event_id = $event_id;
			$log_details->old_user_id = $user_id;
			$log_details->nickname = $nickname;
			db_log(LOG_OBJECT_USER, 'replaced', $log_details, $new_user_id);
		}
		Db::commit();
		
		$this->response['user_id'] = $new_user_id;
		$this->response['nickname'] = $nickname;
	}
	
	function change_player_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Change player on the event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('user_id', 'User id of a player who played on this event. It can be negative for temporary players.');
		$help->request_param('new_user_id', 'If it is different from user_id, player is replaced in this event with the player new_user_id. If it is 0 or negative, user is replaced with a temporary player existing for this event only.', 'user_id is used.');
		$help->request_param('nick', 'Nickname for this event. If it is empty, user name is used.', 'user name is used.');
		
		$help->response_param('user_id', 'New user id.');
		$help->response_param('nickname', 'New nickname.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// add_extra_points
	//-------------------------------------------------------------------------------------------------------
	function add_extra_points_op()
	{
		global $_lang;
		
		$event_id = (int)get_required_param('event_id');
		$user_id = (int)get_required_param('user_id');
		$reason = get_required_param('reason');
		$details = get_optional_param('details');
		$points = (float)get_required_param('points');
		$mvp = (bool)get_optional_param('mvp', 0);
		
		if (empty($reason))
		{
			throw new Exc(get_label('Please enter reason.'));
		}
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('points'), 'INSERT INTO event_extra_points (time, event_id, user_id, reason, details, points, mvp) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?, ?, ?)', $event_id, $user_id, $reason, $details, $points, $mvp);
		list ($points_id) = Db::record(get_label('points'), 'SELECT LAST_INSERT_ID()');
		
		list($user_name) = Db::record(get_label('user'), 'SELECT nu.name FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $user_id);
		$log_details = new stdClass();
		$log_details->user = $user_name;
		$log_details->user_is = $user_id;
		$log_details->event_id = $event_id;
		$log_details->points = $points;
		$log_details->reason = $reason;
		$log_details->mvp = $mvp;
		if (!empty($details))
		{
			$log_details->details = $details;
		}
		db_log(LOG_OBJECT_EXTRA_POINTS, 'created', $log_details, $points_id, $club_id);
		
		Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $event_id);
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM  event_scores_cache WHERE event_id = ?', $event_id);
		Db::exec(get_label('score'), 'DELETE FROM  tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		
		Db::commit();
		
		$this->response['points_id'] = $points_id;
	}
	
	function add_extra_points_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Add extra points.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('user_id', 'User id. The user who is receiving or loosing points.');
		$help->request_param('points', 'Floating number of points to add. Negative means substract. Zero means: add average points per game for this event.');
		$help->request_param('reason', 'Reason for adding/substracting points. Must be not empty.');
		$help->request_param('mvp', 'Non zero if these points should also count in MVP competition.', 'not used in MVP competition.');
		$help->request_param('details', 'Detailed explanation why user recieves or loses points.', 'empty.');
		
		$help->response_param('points_id', 'Id of the created extra points object.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change_extra_points
	//-------------------------------------------------------------------------------------------------------
	function change_extra_points_op()
	{
		$points_id = (int)get_required_param('points_id');
		
		Db::begin();
		list($user_id, $event_id, $tournament_id, $club_id, $old_reason, $old_details, $old_points, $old_mvp) = 
			Db::record(get_label('points'), 'SELECT p.user_id, p.event_id, e.tournament_id, e.club_id, p.reason, p.details, p.points, p.mvp FROM event_extra_points p JOIN events e ON e.id = p.event_id WHERE p.id = ?', $points_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		$reason = get_optional_param('reason', $old_reason);
		if (empty($reason))
		{
			throw new Exc(get_label('Please enter reason.'));
		}
		
		$details = get_optional_param('details', $old_details);
		$points = (float)get_optional_param('points', $old_points);
		$mvp = (bool)get_optional_param('mvp', $old_mvp);
		
		Db::exec(get_label('points'), 'UPDATE event_extra_points SET reason = ?, details = ?, points = ?, mvp = ? WHERE id = ?', $reason, $details, $points, $mvp, $points_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			if ($reason != $old_reason)
			{
				$log_details->reason = $reason;
			}
			if ($details != $old_details)
			{
				$log_details->details = $details;
			}
			if ($points != $old_points)
			{
				$log_details->points = $points;
			}
			if ($mvp != $old_mvp)
			{
				$log_details->mvp = $mvp;
			}
			db_log(LOG_OBJECT_EXTRA_POINTS, 'changed', $log_details, $points_id, $club_id);
			
			Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $event_id);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM  event_scores_cache WHERE event_id = ?', $event_id);
			Db::exec(get_label('score'), 'DELETE FROM  tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}
		Db::commit();
	}
	
	function change_extra_points_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Change extra points.');
		$help->request_param('points_id', 'Id of extra points object.');
		$help->request_param('points', 'Floating number of points to add. Negative means substract. Zero means: add average points per game for this event.', 'remains the same');
		$help->request_param('reason', 'Reason for adding/substracting points. Must be not empty.', 'remains the same');
		$help->request_param('mvp', 'Non zero if these points should also count in MVP competition.', 'remains the same');
		$help->request_param('details', 'Detailed explanation why user recieves or loses points.', 'remains the same');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_extra_points
	//-------------------------------------------------------------------------------------------------------
	function delete_extra_points_op()
	{
		$points_id = (int)get_required_param('points_id');
		
		Db::begin();
		list($club_id, $event_id, $tournament_id) = Db::record(get_label('points'), 'SELECT e.club_id, e.id, e.tournament_id FROM event_extra_points p JOIN events e ON e.id = p.event_id WHERE p.id = ?', $points_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('points'), 'DELETE FROM event_extra_points WHERE id = ?', $points_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_EXTRA_POINTS, 'deleted', NULL, $points_id, $club_id);
			
			Db::exec(get_label('event'), 'UPDATE events SET flags = (flags & ~' . EVENT_FLAG_FINISHED . ') WHERE id = ?', $event_id);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . TOURNAMENT_FLAG_FINISHED . ') WHERE id = ?', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}
		Db::commit();
	}
	
	function delete_extra_points_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Delete extra points.');
		$help->request_param('points_id', 'Id of extra points object.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// create_mailing
	//-------------------------------------------------------------------------------------------------------
	function create_mailing_op()
	{
		$events = get_required_param('events');
		$type = (int)get_optional_param('type', EVENT_EMAIL_INVITE);
		if ($type < 0 || $type >= EVENT_EMAIL_COUNT)
		{
			throw new Exc(get_label('Invalid email type.'));
		}
		
		$time = (int)get_required_param('time');
		if ($time <= 0)
		{
			throw new Exc(get_label('Invalid send time.'));
		}
		
		$flags = (int)get_optional_param('flags', MAILING_FLAG_TO_ATTENDED | MAILING_FLAG_TO_DESIDING);
		if ($flags <= 0)
		{
			throw new Exc(get_label('No recipients.'));
		}
		
		$langs = 0;
		$event_ids = explode(',', $events);
		if (count($event_ids) <= 0)
		{
			throw new Exc(get_label('Unknown [0]', get_label('event')));
		}
		
		$langs = 0;
		foreach ($event_ids as $event_id)
		{
			list($club_id, $tournament_id, $lgs) = Db::record(get_label('event'), 'SELECT club_id, tournament_id, languages FROM events WHERE id = ?', $event_id);
			check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
			$langs |= $lgs;
		}
		$langs = (int)get_optional_param('langs', $langs);
		if (($langs & LANG_ALL) == 0)
		{
			throw new Exc(get_label('No recipients.'));
		}
		
		$mailing_ids = array();
		Db::begin();
		foreach ($event_ids as $event_id)
		{
			// send_count is the counter send_emails.php adds to as it goes. Nothing has been sent
			// yet, and the column is NOT NULL with no default, so the zero has to be put there.
			Db::exec(get_label('mailing'), 'INSERT INTO event_mailings (event_id, send_time, status, flags, langs, type, send_count) VALUES (?, ?, ' . MAILING_WAITING . ', ?, ?, ?, 0)', $event_id, $time, $flags, $langs, $type);
			list ($mailing_id) = Db::record(get_label('mailing'), 'SELECT LAST_INSERT_ID()');
			list ($club_id) = Db::record(get_label('event'), 'SELECT club_id FROM events WHERE id = ?', $event_id);
					
			$log_details = new stdClass();
			$log_details->event_id = $event_id;
			$log_details->send_time = $time;
			$log_details->flags = $flags;
			$log_details->langs = $langs;
			$log_details->type = $type;
			db_log(LOG_OBJECT_EVENT_MAILINGS, 'created', $log_details, $mailing_id, $club_id);
			
			$mailing_ids[] = $mailing_id;
		}
		Db::commit();
		$this->response['mailings'] = $event_ids;
	}
	
	function create_mailing_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, '');
		$help->request_param('events', 'Coma separated array of ids of the events. Mailings will be created for all these events. Examples: "1123,1124,1125", "1123", "1123, 1124".');
		$help->request_param('type', 'Mailing type. Possible values are:<ol><li value="0">invitation email.</li><li>notifiaction that the event has been canceled.</li><li>notification that start time has been changed.</li><li>notification that address has been changed.</li></ol>', '0 (invitation) is used');
		$help->request_param('time', 'When the emails should be sent. In seconds before the event start.');
		$help->request_param('flags', 'To whom the emails should be sent. An integer containing bit combination of:<ol><li value="2">to the club members who are attending the event.</li><li value="4">to the club members who declined to attend the event.</li><li value="8">to the club members who are still deciding whether to attend.</li></ol>', '10 (attanded & deciding) is used');
		$help->request_param('langs', 'To whom the emails should be sent. An integer containing bit combination of:<ol><li value="1">to the club members who speak English.</li><li value="2">to the club members who speak Russian.</li></ol>', 'event languages are used');
		$help->response_param('mailings', 'Array of ids of the newly created mailings.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change_mailing
	//-------------------------------------------------------------------------------------------------------
	function change_mailing_op()
	{
		$mailing_id = (int)get_required_param('mailing_id');
		list($event_id, $tournament_id, $club_id, $old_time, $status, $old_flags, $old_langs, $old_type) = Db::record(get_label('mailing'), 'SELECT e.id, e.tournament_id, e.club_id, m.send_time, m.status, m.flags, m.langs, m.type FROM event_mailings m JOIN events e ON e.id = m.event_id WHERE m.id = ?', $mailing_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
		if ($status != MAILING_WAITING)
		{
			throw new Exc(get_label('Can not change mailing. Some emails are already sent.', get_label('mailing')));
		}
		
		$type = (int)get_optional_param('type', $old_type);
		if ($type < 0 || $type >= EVENT_EMAIL_COUNT)
		{
			throw new Exc(get_label('Invalid email type.'));
		}
		
		$time = (int)get_optional_param('time', $old_time);
		if ($time <= 0)
		{
			throw new Exc(get_label('Invalid send time.'));
		}
		
		$flags = (int)get_optional_param('flags', $old_flags);
		if ($flags <= 0)
		{
			throw new Exc(get_label('No recipients.'));
		}
		
		$langs = (int)get_optional_param('langs', $old_langs);
		if (($langs & LANG_ALL) == 0)
		{
			throw new Exc(get_label('No recipients.'));
		}
		
		Db::begin();
		Db::exec(get_label('mailing'), 'UPDATE event_mailings SET type = ?, send_time = ?, flags = ?, langs = ? WHERE id = ?', $type, $time, $flags, $langs, $mailing_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			if ($type != $old_type)
			{
				$log_details->type = $type;
			}
			if ($time != $old_time)
			{
				$log_details->time = $time;
			}
			if ($flags != $old_flags)
			{
				$log_details->flags = $flags;
			}
			if ($langs != $old_langs)
			{
				$log_details->langs = $langs;
			}
			db_log(LOG_OBJECT_EVENT_MAILINGS, 'changed', $log_details, $mailing_id, $club_id);
		}
		Db::commit();
	}
	
	function change_mailing_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, '');
		$help->request_param('mailing_id', 'Id of the event mailing.');
		$help->request_param('type', 'Mailing type. Possible values are:<ol><li value="0">invitation email.</li><li>notifiaction that the event has been canceled.</li><li>notification that start time has been changed.</li><li>notification that address has been changed.</li></ol>', 'remains the same.');
		$help->request_param('time', 'When the emails should be sent. In seconds before the event start.', 'remains the same.');
		$help->request_param('flags', 'To whom the emails should be sent. An integer containing bit combination of:<ol><li value="2">to the club members who are attending the event.</li><li value="4">to the club members who declined to attend the event.</li><li value="8">to the club members who are still deciding whether to attend.</li></ol>', 'remains the same.');
		$help->request_param('langs', 'To whom the emails should be sent. An integer containing bit combination of:<ol><li value="1">to the club members who speak English.</li><li value="2">to the club members who speak Russian.</li></ol>', 'remains the same.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// delete_mailing
	//-------------------------------------------------------------------------------------------------------
	function delete_mailing_op()
	{
		$mailing_id = (int)get_required_param('mailing_id');
		list($event_id, $tournament_id, $club_id) = Db::record(get_label('mailing'), 'SELECT e.id, e.tournament_id, e.club_id FROM event_mailings m JOIN events e ON e.id = m.event_id WHERE m.id = ?', $mailing_id);
		check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
		
		Db::begin();
		Db::exec(get_label('mailing'), 'DELETE FROM event_mailings WHERE id = ?', $mailing_id);
		db_log(LOG_OBJECT_EVENT_MAILINGS, 'deleted', new stdClass(), $mailing_id, $club_id);
		Db::commit();
	}
	
	function delete_mailing_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, '');
		$help->request_param('mailing_id', 'Id of the event mailing.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// to_tournament
	//-------------------------------------------------------------------------------------------------------
	// The names of a piece of a split event: the name of the event it came out of with the date of
	// its first game added, in every language the site speaks - which is what makes the pieces of
	// one long event tell each other apart wherever they are listed.
	private function dated_event_name_id($name_id, $timestamp, $timezone)
	{
		$names = new Names($name_id, get_label('event name'));
		$by_lang = array();
		$lang = LANG_NO;
		while (($lang = get_next_lang($lang)) != LANG_NO)
		{
			$by_lang[$lang] = trim($names->get_name($lang) . ' ' . format_date($timestamp, $timezone, false, $lang));
		}
		$dated = Names::from_languages($by_lang, get_label('event name'));
		return $dated->get_id();
	}

	// An event that ran longer than an event may, dealt out into events that fit. It happens when a
	// long event is made a season: a season runs over a stretch of days, but each of its events is
	// one sitting, so the games have to be dealt out into sittings.
	//
	// A piece is bounded by where its games start, not where they end: a game nobody ever closed
	// carries an end days after everybody went home, and such a game must not drag a piece of its
	// own out of nothing. The end of a piece is the end of its last game all the same, only never
	// further from its start than the limit - which is what keeps every piece inside it.
	//
	// The first piece is the event itself, with its name and everything else it had; each of the
	// rest is a copy of it holding the games that did not fit. Registrations stay with the event
	// they were made for - they are in the tournament as well by now, which is where a season
	// reads them from.
	//
	// Returns how many events were created.
	private function split_long_event($event_id, $club_id, $name_id, $timezone)
	{
		$games = array();
		$query = new DbQuery('SELECT id, start_time, end_time, json FROM games WHERE event_id = ? ORDER BY start_time, id', $event_id);
		while ($row = $query->next())
		{
			$game = new stdClass();
			list($game->id, $game->start, $game->end, $game->json) = $row;
			$game->start = (int)$game->start;
			$game->end = (int)$game->end;
			$games[] = $game;
		}

		if (count($games) == 0)
		{
			// There is nothing to go by and nothing that needs a day of its own either, so the
			// event keeps the start it has and is cut to what an event may last.
			Db::exec(get_label('event'), 'UPDATE events SET duration = ' . EVENT_MAX_DURATION . ' WHERE id = ? AND duration > ' . EVENT_MAX_DURATION, $event_id);
			if (Db::affected_rows() > 0)
			{
				$log_details = new stdClass();
				$log_details->duration = EVENT_MAX_DURATION;
				db_log(LOG_OBJECT_EVENT, 'changed', $log_details, $event_id, $club_id);
			}
			return 0;
		}

		$pieces = array();
		$count = count($games);
		for ($i = 0; $i < $count; )
		{
			$start = $games[$i]->start;
			// The first game of a piece always goes in, even one that alone ran past the limit: a
			// game can not be cut in half, and without this there would be no way forward at all.
			$piece = array($games[$i]);
			++$i;
			// Strictly inside the limit, so that the duration below, which is capped at it, still
			// reaches every game the piece holds.
			while ($i < $count && $games[$i]->start - $start < EVENT_MAX_DURATION)
			{
				$piece[] = $games[$i];
				++$i;
			}
			$pieces[] = $piece;
		}

		// An event named by default after its day has its pieces named the same way, each after its own
		// day, and not with a second date added to the first.
		list ($event_start) = Db::record(get_label('event'), 'SELECT start_time FROM events WHERE id = ?', $event_id);
		$default_name = is_default_event_name($name_id, $event_start, $timezone);

		$created = 0;
		$is_first = true;
		foreach ($pieces as $piece)
		{
			$start = $piece[0]->start;
			$end = $start;
			foreach ($piece as $game)
			{
				// A game whose end was never written stands for its start, and so does the one
				// game in the base whose end is before it.
				$end = max($end, $game->start, $game->end);
			}
			$end = min($end, $start + EVENT_MAX_DURATION);

			if ($is_first)
			{
				$is_first = false;
				$log_details = new stdClass();
				$first_name_id = $default_name ? default_event_name_id($start, $timezone) : $name_id;
				Db::exec(get_label('event'), 'UPDATE events SET start_time = ?, duration = ?, name_id = ? WHERE id = ?', $start, $end - $start, $first_name_id, $event_id);
				if ($first_name_id != $name_id)
				{
					$log_details->name_id = $first_name_id;
				}
				$log_details->start = $start;
				$log_details->duration = $end - $start;
				db_log(LOG_OBJECT_EVENT, 'changed', $log_details, $event_id, $club_id);
				continue;
			}

			$piece_name_id = $default_name ? default_event_name_id($start, $timezone) : $this->dated_event_name_id($name_id, $start, $timezone);
			// Everything but the dates and the name is what the event it came out of has: that one
			// is in the tournament already and flagged the way an event of a season is. Only misc
			// is left out - it holds the seating of that event, which is not this one's.
			Db::exec(get_label('event'),
				'INSERT INTO events (name_id, start_time, duration, address_id, club_id, notes, flags, languages, scoring_id, scoring_version, scoring_options, standings_settings, tournament_id, rules, fee, currency_id, round, players, tables, games)' .
					' SELECT ?, ?, ?, address_id, club_id, notes, flags, languages, scoring_id, scoring_version, scoring_options, standings_settings, tournament_id, rules, fee, currency_id, round, players, tables, games' .
					' FROM events WHERE id = ?',
				$piece_name_id, $start, $end - $start, $event_id);
			list ($piece_id) = Db::record(get_label('event'), 'SELECT LAST_INSERT_ID()');

			$log_details = new stdClass();
			$log_details->name_id = $piece_name_id;
			$log_details->club_id = $club_id;
			$log_details->start = $start;
			$log_details->duration = $end - $start;
			$log_details->split_from = (int)$event_id;
			db_log(LOG_OBJECT_EVENT, 'created', $log_details, $piece_id, $club_id);

			foreach ($piece as $game)
			{
				if (is_null($game->json))
				{
					Db::exec(get_label('game'), 'UPDATE games SET event_id = ? WHERE id = ?', $piece_id, $game->id);
					continue;
				}
				$json = json_decode($game->json);
				$json->eventId = (int)$piece_id;
				Db::exec(get_label('game'), 'UPDATE games SET event_id = ?, json = ? WHERE id = ?', $piece_id, json_encode($json), $game->id);
			}
			++$created;
		}
		return $created;
	}

	function to_tournament_op()
	{
		global $_lang;

		$event_id = (int)get_required_param('event_id');

		Db::begin();
		list($club_id, $name, $address_id, $start_time, $duration, $langs, $notes, $fee, $currency_id, $scoring_id, $scoring_version, $scoring_options, $rules, $flags, $lat, $lon, $name_id, $timezone) =
			Db::record(get_label('event'),
				'SELECT e.club_id, ne.name, e.address_id, e.start_time, e.duration, e.languages, e.notes, e.fee, e.currency_id, e.scoring_id, e.scoring_version, e.scoring_options, e.rules, e.flags, a.lat, a.lon, e.name_id, ct.timezone'.
				' FROM events e'.
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0'.
				' JOIN addresses a ON a.id = e.address_id'.
				' JOIN cities ct ON ct.id = a.city_id'.
				' WHERE e.id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);

		// What kind of tournament the event becomes. An ordinary one is played in one go, so the
		// event stays whole and becomes its only round. A long-term one is a season, played on the
		// club's ordinary days, so the event stays an event of its own and is dealt out into the
		// sittings it was really played in - which is the only way a long event ever gets short.
		//
		// Left unsaid, the length of the event decides, the same way the dialog offers it.
		$long_term = (int)get_optional_param('long_term', $duration > EVENT_MAX_DURATION ? 1 : 0) != 0;
		$tournament_flags = $long_term ? TOURNAMENT_FLAG_LONG_TERM : 0;
		// The broadcast stays set up the way it was. The overlays read the roles off the event, but
		// the tournament has its own switch, which is what its page of broadcasts shows and what every
		// round is given: left on the event alone, it showed as off for the tournament.
		if ($flags & EVENT_FLAG_HIDE_ROLES)
		{
			$tournament_flags |= TOURNAMENT_FLAG_HIDE_ROLES;
		}

		Db::exec(
			get_label('tournament'),
			// Nobody has said how many players a tournament grown out of a single event is laid
			// out for. The column is NOT NULL with no default and a strict MySQL wants it named.
			'INSERT INTO tournaments (name_id, club_id, address_id, start_time, duration, langs, notes, fee, currency_id, scoring_id, scoring_version, scoring_options, rules, flags, num_players) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
			$name_id, $club_id, $address_id, $start_time, $duration, $langs, $notes, $fee, $currency_id, $scoring_id, $scoring_version, $scoring_options, $rules, $tournament_flags);
		list ($tournament_id) = Db::record(get_label('tournament'), 'SELECT LAST_INSERT_ID()');
		
		$log_details = new stdClass();
		$log_details->name = $name;
		$log_details->name_id = $name_id;
		$log_details->club_id = $club_id; 
		$log_details->address_id = $address_id; 
		$log_details->start = $start_time;
		$log_details->duration = $duration;
		$log_details->langs = $langs;
		$log_details->notes = $notes;
		$log_details->fee = $fee;
		$log_details->currency_id = $currency_id;
		$log_details->scoring_id = $scoring_id;
		$log_details->scoring_version = $scoring_version;
		$log_details->scoring_options = $scoring_options;
		$log_details->rules_code = $rules;
		$log_details->flags = $tournament_flags;
		db_log(LOG_OBJECT_TOURNAMENT, 'created', $log_details, $tournament_id, $club_id);
		
		$query = new DbQuery('SELECT e.user_id, e.flags, u.city_id, u.rating FROM event_regs e JOIN users u ON u.id = e.user_id WHERE e.event_id = ?', $event_id);
		while ($row = $query->next())
		{
			list($user_id, $user_flags, $user_city_id, $user_rating) = $row;
			$user_flags &= USER_PERM_MASK;
			// Note that we are loosing user custom picture here if exists. We can fix it in the future if it is a problem.
			Db::exec(get_label('registration'), 'INSERT IGNORE INTO tournament_regs (tournament_id, user_id, flags, city_id, rating) values (?, ?, ?, ?, ?)', $tournament_id, $user_id, $user_flags, $user_city_id, $user_rating);
		}
		update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);

		// The games go into the tournament while they are all still in the one event. The split
		// below deals them out between events afterwards, and whichever event a game lands in, the
		// tournament it belongs to is the same.
		$query = new DbQuery('SELECT id, json FROM games WHERE event_id = ?', $event_id);
		while ($row = $query->next())
		{
			list ($game_id, $game) = $row;
			if (is_null($game))
			{
				continue;
			}
			$game = json_decode($game);

			$game->tournamentId = (int)$tournament_id;
			Db::exec(get_label('game'), 'UPDATE games SET tournament_id = ?, json = ? WHERE id = ?', $tournament_id, json_encode($game), $game_id);
		}

		// Now that they are tournament games, their players are rating players from them on.
		refresh_rating_players(query_user_ids(new DbQuery('SELECT DISTINCT p.user_id FROM players p JOIN games g ON g.id = p.game_id WHERE g.event_id = ?', $event_id)));

		if ($long_term)
		{
			// An event of a season is seen on its own and keeps the name it was played under - the
			// change op does the same to an event moved into a long-term tournament by hand.
			$flags &= ~EVENT_MASK_HIDDEN;
			Db::exec(
				get_label('event'),
				'UPDATE events SET tournament_id = ?, flags = ? WHERE id = ?', $tournament_id, $flags, $event_id);
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			$log_details->flags = $flags;
			db_log(LOG_OBJECT_EVENT, 'changed', $log_details, $event_id, $club_id);

			$this->response['events_created'] = $this->split_long_event($event_id, $club_id, $name_id, $timezone);

			// The games are in other events now, so what each event scored and who placed where in
			// it has to be counted again. Clearing the finished flag is what asks
			// complete_competitions.php for that - see rebuild_places below.
			Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ' . (~EVENT_FLAG_FINISHED) . ' WHERE tournament_id = ?', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		}
		else
		{
			$name = get_label('main round');
			$name_id = get_round_name_id(0);
			$flags |= EVENT_MASK_HIDDEN;
			Db::exec(
				get_label('event'),
				'UPDATE events SET tournament_id = ?, flags = ?, name_id = ? WHERE id = ?', $tournament_id, $flags, $name_id, $event_id);
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			$log_details->name = $name;
			$log_details->name_id = $name_id;
			$log_details->flags = $flags;
			db_log(LOG_OBJECT_EVENT, 'changed', $log_details, $event_id, $club_id);
		}

		Db::commit();

		$this->response['tournament_id'] = $tournament_id;
	}

	function to_tournament_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Creates a tournament out of an event. An ordinary tournament is played in one go, so the event becomes its only round. A long-term tournament is a season played on the club\'s ordinary days, so the event stays an event of its own and, when it is longer than an event may last, it is dealt out into the sittings its games were really played in - each of them an event named after it with the date of its first game.');
		$help->request_param('event_id', 'Event id to convert to a tournament.');
		$help->request_param('long_term', 'Whether the tournament is a long-term one: 1 - yes, 0 - no.', 'yes for an event longer than ' . EVENT_MAX_DURATION_DAYS . ' days, no for a shorter one.');
		$help->response_param('tournament_id', 'Id of the tournament.');
		$help->response_param('events_created', 'How many events the event was dealt out into beyond itself. Only for a long-term tournament.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// rebuild_places
	//-------------------------------------------------------------------------------------------------------
	function rebuild_places_op()
	{
		$event_id = (int)get_optional_param('event_id', 0);

		Db::begin();
		if ($event_id > 0)
		{
			list($event_id, $tournament_id, $club_id) = Db::record(get_label('event'), 'SELECT e.id, e.tournament_id, e.club_id FROM events e WHERE e.id = ?', $event_id);
			check_permissions(PERMISSION_MANAGER, $club_id, $event_id, $tournament_id);
			Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ' . (~EVENT_FLAG_FINISHED) . ' WHERE id = ?', $event_id);
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
			Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ' . (~EVENT_FLAG_FINISHED));
		}
		db_log(LOG_OBJECT_EVENT, 'rebuild_places', NULL, $event_id);
		Db::commit();
	}
	
	function rebuild_places_op_help()
	{
		$help = new ApiHelp(PERMISSION_MANAGER, 'Schedules event places for rebuild. It is needed when in user events view the place taken is wrong.');
		$help->request_param('event_id', 'Event id to rebuild places.', 'places are rebuilt for all events');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// comment
	//-------------------------------------------------------------------------------------------------------
	function comment_op()
	{
		global $_profile, $_lang;
		
		check_permissions(PERMISSION_USER);
		$event_id = (int)get_required_param('id');
		$comment = prepare_message(get_required_param('comment'));
		$lang = detect_lang($comment);
		if ($lang == LANG_NO)
		{
			$lang = $_lang;
		}
		
		Db::exec(get_label('comment'), 'INSERT INTO event_comments (time, user_id, comment, event_id, lang) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?)', $_profile->user_id, $comment, $event_id, $lang);
		
		list($event_id, $event_name_id, $event_start_time, $event_timezone) =
			Db::record(get_label('event'),
				'SELECT e.id, e.name_id, e.start_time, c.timezone FROM events e' .
				' JOIN addresses a ON a.id = e.address_id' .
				' JOIN cities c ON c.id = a.city_id' .
				' WHERE e.id = ?', $event_id);

		// Those who are coming and those who have commented, apart from the one who comments now.
		$query = new DbQuery(
			'(SELECT u.id, u.def_lang FROM users u' .
			' JOIN event_regs eu ON u.id = eu.user_id' .
			' WHERE eu.coming_odds > 0 AND eu.event_id = ?)' .
			' UNION DISTINCT ' .
			' (SELECT DISTINCT u.id, u.def_lang FROM users u' .
			' JOIN event_comments c ON c.user_id = u.id' .
			' WHERE c.event_id = ?)', $event_id, $event_id);
		// The name of the event in each notification is in the language of the notification.
		while ($row = $query->next())
		{
			list($user_id, $user_lang) = $row;
			if ($user_id == $_profile->user_id)
			{
				continue;
			}
			$text = in_lang($user_lang, function() use ($event_name_id, $user_lang, $event_start_time, $event_timezone, $comment)
			{
				global $_profile;
				return get_label('[0] commented on [1] on [2]: [3]',
					notification_name($_profile->user_name),
					notification_name(notification_name_of($event_name_id, $user_lang)),
					format_date($event_start_time, $event_timezone, true),
					notification_quote($comment));
			});
			notify($user_id, NOTIFICATION_COMMENT_EVENT, $event_id, $text, 'event_info.php?id=' . $event_id);
		}
	}
	
	function comment_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Leave a comment on the event.');
		$help->request_param('id', 'Event id.');
		$help->request_param('comment', 'Comment text.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// add_registration
	//-------------------------------------------------------------------------------------------------------
	function add_registration_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != NULL)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$event_id = (int)get_required_param('event_id');
		$flags = (int)get_optional_param('access_flags', USER_PERM_PLAYER) & USER_PERM_MASK;
		if ($flags == 0)
		{
			throw new Exc(get_label('Please choose at least one role for the user.'));
		}
		$flags += USER_EVENT_NEW_PLAYER_FLAGS;
		if (isset($_REQUEST['exhibition']) && (int)$_REQUEST['exhibition'])
		{
			$flags |= USER_FLAG_EXHIBITION_PLAYER;
		}

		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_REFEREE, $user_id, $club_id, $event_id, $tournament_id);
		// Whoever registers gives only what they have the right to give: a referee does not make
		// managers, and a player registering themselves only plays, and counts in the standings.
		// The roles go on into the tournament - see register_event_user_in_tournament().
		// Registered again: a referee keeps the manager a manager, and a player changes nothing.
		$manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $event_id, $tournament_id);
		$referee = $manager || is_permitted(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		if (!$manager)
		{
			$flags &= ~(USER_PERM_MASK & ~(USER_PERM_PLAYER | USER_PERM_REFEREE));
			if (($flags & USER_PERM_MASK) == 0)
			{
				throw new Exc(get_label('Please choose at least one role for the user.'));
			}
		}
		if (!$referee)
		{
			$flags = ($flags & ~(USER_PERM_MASK | USER_FLAG_EXHIBITION_PLAYER)) | USER_PERM_PLAYER;
		}

		$query = new DbQuery('SELECT flags FROM event_regs WHERE user_id = ? AND event_id = ?', $user_id, $event_id);
		$row = $query->next();
		if (!$row)
		{
			Db::exec(get_label('registration'), 'INSERT INTO event_regs (user_id, event_id, flags) values (?, ?, ?)', $user_id, $event_id, $flags);
			register_event_user_in_tournament($tournament_id, $user_id, $club_id, $flags, true);
			$log_details = new stdClass();
			$log_details->event_id = $event_id;
			db_log(LOG_OBJECT_USER, 'joined event', $log_details, $user_id, $club_id);
		}
		else if ($referee)
		{
			if (!$manager)
			{
				$flags |= (int)$row[0] & USER_PERM_MANAGER;
			}
			Db::exec(get_label('registration'), 'UPDATE event_regs SET flags = ? WHERE user_id = ? AND event_id = ?', $flags, $user_id, $event_id);
		}
		else
		{
			$flags = (int)$row[0];
		}

		// If exhibition-player flag is set, invalidate scoring cache and re-run event/tournament
		// so event_places and (if applicable) tournament_places rebuild without the player.
		if (($flags & USER_FLAG_EXHIBITION_PLAYER) != 0)
		{
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
			Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ~' . EVENT_FLAG_FINISHED . ' WHERE id = ?', $event_id);
			if ($tournament_id > 0)
			{
				Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
			}
		}
		Db::commit();
		
		$this->response['event_id'] = $event_id;
		$this->response['user_id'] = $user_id;
	}
	
	function add_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Register user to an event.');
		$help->request_param('user_id', 'User id. If the user is a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('event_id', 'Event id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('event_id', 'Event id.');
		$help->response_param('access_flags', 'A bit-set of user permissions for this event. 1 - player; 2 - referee; 4 - manager. Only managers make managers, and a referee registering a manager again keeps them a manager. A user registering themselves is a player, without the exhibition flag; registered already, they change nothing.', '1 - player.');
		$help->request_param('exhibition', 'Exhibition-player flag. 1 to mark. Excludes the player from event standings while their games still count in overall statistics.', 'not set.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// remove_registration
	//-------------------------------------------------------------------------------------------------------
	function remove_registration_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != NULL)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$event_id = (int)get_required_param('event_id');
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_REFEREE, $user_id, $club_id, $event_id, $tournament_id);

		list($reg_flags) = Db::record(get_label('registration'), 'SELECT flags FROM event_regs WHERE user_id = ? AND event_id = ?', $user_id, $event_id);
		Db::exec(get_label('registration'), 'DELETE FROM event_regs WHERE user_id = ? AND event_id = ?', $user_id, $event_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->event_id = $event_id;
			db_log(LOG_OBJECT_USER, 'left event', $log_details, $user_id, $club_id);

			// If the removed registration was an exhibition player, invalidate scoring caches
			// and re-run event/tournament so standings include (or reflect the absence of) the player.
			if (($reg_flags & USER_FLAG_EXHIBITION_PLAYER) != 0)
			{
				Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
				Db::exec(get_label('event'), 'UPDATE events SET flags = flags & ~' . EVENT_FLAG_FINISHED . ' WHERE id = ?', $event_id);
				if ($tournament_id > 0)
				{
					Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
					Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
				}
			}
		}
		Db::commit();
		
		$this->response['event_id'] = $event_id;
		$this->response['user_id'] = $user_id;
	}
	
	function remove_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Remove user from the registrations to the event.');
		$help->request_param('user_id', 'User id. If the user is not a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('event_id', 'Event id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('event_id', 'Event id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// add_broadcast
	//-------------------------------------------------------------------------------------------------------
	function add_broadcast_op()
	{
		global $_profile;
		
		$event_id = (int)get_required_param('event_id');
		$table = (int)get_required_param('table');
		$day = (int)get_required_param('day');
		$url = get_required_param('url');
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		list ($part) = Db::record(get_label('broadcast'), 'SELECT max(part_num) FROM event_broadcasts WHERE event_id = ? AND day_num = ? AND table_num = ?', $event_id, $day, $table);
		if (is_null($part))
		{
			$part = 1;
		}
		else
		{
			++$part;
		}
		
		Db::exec(get_label('broadcast'), 'INSERT INTO event_broadcasts (event_id, day_num, table_num, part_num, url, status) VALUES (?, ?, ?, ?, ?, 0)', $event_id, $day, $table, $part, $url);
		
		$log_details = new stdClass();
		$log_details->event_id = $event_id;
		$log_details->day = $day;
		$log_details->table = $table;
		$log_details->part = $part;
		$log_details->url = $url;
		db_log(LOG_OBJECT_EVENT_BROADCAST, 'created', $log_details, $_profile->user_id, $club_id);
		
		Db::commit();
		
		$this->response['part'] = $part;
	}
	
	function add_broadcast_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Add video broadcast to the event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table', 'Table number starting from 0.'); 
		$help->request_param('day', 'Day number of the broadcast.'); 
		$help->request_param('url', 'Broadcast URL.'); 
		$help->response_param('part', 'Broadcast number in the day for a table.'); 
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change_broadcast
	//-------------------------------------------------------------------------------------------------------
	function change_broadcast_op()
	{
		global $_profile;
		
		$event_id = (int)get_required_param('event_id');
		$table = (int)get_required_param('table');
		$day = (int)get_required_param('day');
		$part = (int)get_required_param('part');
		$url = get_required_param('url');
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('broadcast'), 'UPDATE event_broadcasts SET url = ? WHERE event_id = ? AND day_num = ? AND table_num = ? AND part_num = ?', $url, $event_id, $day, $table, $part);
		
		$log_details = new stdClass();
		$log_details->event_id = $event_id;
		$log_details->day = $day;
		$log_details->table = $table;
		$log_details->part = $part;
		$log_details->url = $url;
		db_log(LOG_OBJECT_EVENT_BROADCAST, 'changed', $log_details, $_profile->user_id, $club_id);
		
		Db::commit();
		
		$this->response['part'] = $part;
	}
	
	function change_broadcast_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Change video broadcast for the event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table', 'Table number starting from 0.'); 
		$help->request_param('day', 'Day number of the broadcast.'); 
		$help->request_param('part', 'Broadcast number in the day for a table.'); 
		$help->request_param('url', 'Broadcast URL.'); 
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// remove_broadcast
	//-------------------------------------------------------------------------------------------------------
	function remove_broadcast_op()
	{
		global $_profile;
		
		$event_id = (int)get_required_param('event_id');
		$table = (int)get_required_param('table');
		$day = (int)get_required_param('day');
		$part = (int)get_required_param('part');
		
		Db::begin();
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		Db::exec(get_label('broadcast'), 'DELETE FROM event_broadcasts WHERE event_id = ? AND day_num = ? AND table_num = ? AND part_num = ?', $event_id, $day, $table, $part);
		Db::exec(get_label('broadcast'), 'UPDATE event_broadcasts SET part_num = part_num - 1 WHERE event_id = ? AND day_num = ? AND table_num = ? AND part_num > ?', $event_id, $day, $table, $part);
		
		$log_details = new stdClass();
		$log_details->event_id = $event_id;
		$log_details->day = $day;
		$log_details->table = $table;
		$log_details->part = $part;
		db_log(LOG_OBJECT_EVENT_BROADCAST, 'removed', $log_details, $_profile->user_id, $club_id);
		
		Db::commit();
		
		$this->response['part'] = $part;
	}
	
	function remove_broadcast_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Remove video broadcast from the event.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('table', 'Table number starting from 0.'); 
		$help->request_param('day', 'Day number of the broadcast.'); 
		$help->request_param('part', 'Broadcast number in the day for a table.'); 
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// set_scheme
	//-------------------------------------------------------------------------------------------------------
	function set_scheme_op()
	{
		$event_id = (int)get_required_param('event_id');
		$players = (int)get_optional_param('players', 0);
		$tables = (int)get_optional_param('tables', 0);
		$games = (int)get_optional_param('games', 0);
		
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE, $club_id, $event_id, $tournament_id);
		
		// A round of a tournament is not set up from here. Its tournament sets the scheme for
		// every round at once, and the team size with it, and letting a second operation write
		// the same rows is how the two come to disagree. See api/ops/tournament.php.
		if (!is_null($tournament_id))
		{
			throw new Exc(get_label('A round of a tournament is set up through the tournament.'));
		}
		
		Db::begin();
		$old = Db::record(get_label('event'), 'SELECT players, tables, games FROM events WHERE id = ?', $event_id);
		
		$players = $players > 0 ? $players : NULL;
		$tables = $tables > 0 ? $tables : NULL;
		$games = $games > 0 ? $games : NULL;
		Db::exec(get_label('event'), 'UPDATE events SET players = ?, tables = ?, games = ? WHERE id = ?',
			$players, $tables, $games, $event_id);
		
		// The seating that is stored was made for the scheme that was stored. Keeping it would
		// seat people by a scheme nobody is running any more.
		$cleared = clear_event_seating_on_scheme_change($event_id,
			array($old[0], $old[1], $old[2]), array($players, $tables, $games)) ? 1 : 0;
		
		Db::commit();
		
		$this->response['seatings_cleared'] = $cleared;
	}
	
	function set_scheme_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE, 'Set how many play at an event, at how many tables, and how many games each of them plays. Only for an event of its own: a round of a tournament is set up through its tournament, which keeps the scheme of every round together.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('players', 'How many play. 0 for not settled yet.', 'not settled.');
		$help->request_param('tables', 'How many tables they play at. 0 for not settled yet.', 'not settled.');
		$help->request_param('games', 'How many games each of them plays. 0 for not settled yet.', 'not settled.');
		$help->response_param('seatings_cleared', '1 when the seating was thrown away because the scheme it was made for is gone, 0 otherwise.');
		return $help;
	}
	//-------------------------------------------------------------------------------------------------------
	// bind_broadcast_games
	//-------------------------------------------------------------------------------------------------------
	function bind_broadcast_games_op()
	{
		$event_id = (int)get_required_param('event_id');
		
		list($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);
		
		// A game played now is tied to its broadcast as it is written down, so this is for the
		// rounds played before any of that existed, and for the ones whose addresses went in
		// after the games did. Nothing that already has a video is touched.
		$result = broadcast_bind_event($event_id);
		
		$this->response['bound'] = $result->bound;
		$this->response['had'] = $result->had;
		$this->response['unplaced'] = $result->unplaced;
		$this->response['untimed'] = $result->untimed;
		$this->response['untabled'] = $result->untabled;
	}
	
	function bind_broadcast_games_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_REFEREE, 'Tie the games of an event that have no video to the broadcasts of their table, by the moment each game began. Games that already have a video are left alone.');
		$help->request_param('event_id', 'Event id.');
		$help->response_param('bound', 'How many games were tied to a broadcast by this call.');
		$help->response_param('had', 'How many games had a video already.');
		$help->response_param('unplaced', 'How many games are still without one - no broadcast of their table was on the air when they began.');
		$help->response_param('untimed', 'How many games carry no start time to go on.');
		$help->response_param('untabled', 'How many games do not say which table they were played at. Games stopped leaving that out in the middle of 2025; before that the table can only be told where the round was broadcast from one.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// import_seating
	//-------------------------------------------------------------------------------------------------------
	private function fill_seating_mapping($misc, $event_id, $tournament_id)
	{
		$available_spots = array();
		$taken_spots = array();
		for ($i = 0; $i < count($misc->seating->mapping); ++$i)
		{
			$p = $misc->seating->mapping[$i];
			if (is_object($p))
			{
				if (!isset($p->id) || $p->id <= 0)
				{
					$available_spots[] = $i;
				}
				else
				{
					$taken_spots[$p->id] = $i;
				}
			}
			else if ($p <= 0)
			{
				$available_spots[] = $i;
			}
			else
			{
				$taken_spots[$p] = $i;
			}
		}

		$regs = array();
		if (is_null($tournament_id))
		{
			$query = new DbQuery('SELECT user_id FROM event_regs WHERE event_id = ? AND (flags & ' . USER_PERM_PLAYER . ') <> 0', $event_id);
			while ($row = $query->next())
			{
				$user_id = (int)$row[0];
				if (!array_key_exists($user_id, $taken_spots))
				{
					$regs[] = $user_id;
				}
			}
		}
		else
		{
			$query = new DbQuery('SELECT user_id FROM tournament_regs WHERE tournament_id = ? AND (flags & ' . USER_PERM_PLAYER . ') <> 0', $tournament_id);
			while ($row = $query->next())
			{
				$user_id = (int)$row[0];
				if (!array_key_exists($user_id, $taken_spots))
				{
					$regs[] = $user_id;
				}
			}
		}

		if (count($available_spots) < count($regs))
		{
			if (is_null($tournament_id))
			{
				list($scoring, $scoring_id, $scoring_version, $scoring_options, $round_num) = Db::record(get_label('scoring'), 'SELECT s.scoring, s.scoring_id, s.version, e.scoring_options, e.round FROM events e JOIN scoring_versions s ON s.scoring_id = e.scoring_id AND s.version = e.scoring_version WHERE e.id = ?', $event_id);
				$scoring = json_decode($scoring);
				$scoring->id = (int)$scoring_id;
				$scoring->version = (int)$scoring_version;
				$scoring_options = json_decode($scoring_options);
				$players = event_scores($event_id, null, 0, $scoring, $scoring_options, null, $round_num);
			}
			else
			{
				list($scoring, $scoring_id, $scoring_version, $normalizer, $normalizer_id, $normalizer_version, $scoring_options, $tournament_flags) = Db::record(get_label('scoring'),
					'SELECT s.scoring, s.scoring_id, s.version, n.normalizer, n.normalizer_id, n.version, t.scoring_options, t.flags'.
					' FROM tournaments t'.
					' JOIN scoring_versions s ON s.scoring_id = t.scoring_id AND s.version = t.scoring_version'.
					' LEFT OUTER JOIN normalizer_versions n ON n.normalizer_id = t.normalizer_id AND s.version = t.normalizer_version'.
					' WHERE t.id = ?', $tournament_id);
				$scoring = json_decode($scoring);
				$scoring->id = (int)$scoring_id;
				$scoring->version = (int)$scoring_version;
				$scoring_options = json_decode($scoring_options);
				if (!is_null($normalizer))
				{
					$normalizer = json_decode($normalizer);
					$normalizer->id = (int)$normalizer_id;
					$normalizer->version = (int)$normalizer_version;
				}
				$players = tournament_scores($tournament_id, $tournament_flags, null, 0, $scoring, $normalizer, $scoring_options);
			}

			$new_regs = array();
			foreach ($players as $p)
			{
				if (!array_key_exists($p->id, $taken_spots))
				{
					$new_regs[] = $p->id;
				}
			}

			if (count($available_spots) < count($new_regs))
			{
				$regs = $new_regs;
			}
		}

		$j = 0;
		foreach ($available_spots as $i)
		{
			if ($j >= count($regs))
			{
				break;
			}

			$p = $misc->seating->mapping[$i];
			$user_id = (int)$regs[$j];
			if (is_object($p))
			{
				$p->id = $user_id;
			}
			else
			{
				$misc->seating->mapping[$i] = $user_id;
			}
			Db::exec(get_label('registration'), 'INSERT IGNORE INTO event_regs (user_id, event_id, flags) values (?, ?, ?)', $user_id, $event_id, USER_PERM_PLAYER | USER_EVENT_NEW_PLAYER_FLAGS);
			++$j;
		}
	}

	// Both kinds of seating file arrive through here, and which kind it is is read out of the
	// file itself. Our own sheet names the players in their seats and is taken at its word: see
	// seating_to_text() in include/seating.php for what is in it and seating_export.php for
	// where it comes from.
	//
	// A DimTom file is taken at its word as well when it names players this round knows - which
	// is what one exported from here carries. Otherwise it says only how the games are arranged,
	// and the site fits the registered players to the arrangement as well as it can.
	function import_seating_op()
	{
		global $_FILES;

		$event_id = (int)get_required_param('event_id');
		list($club_id, $tournament_id, $misc_str, $event_players, $event_tables, $event_games, $event_round) =
			Db::record(get_label('event'),
				'SELECT club_id, tournament_id, misc, players, tables, games, round FROM events WHERE id = ?',
				$event_id);
		check_permissions(PERMISSION_REFEREE, $club_id, $event_id, $tournament_id);

		$event_players = (int)$event_players;
		$event_tables  = (int)$event_tables;
		$event_games   = (int)$event_games;
		$event_round   = (int)$event_round;

		if (!isset($_FILES['file']))
		{
			throw new FatalExc(get_label('Failed to upload [0].', get_label('file')));
		}
		$file = $_FILES['file'];

		$src_filename = $file['name'];
		if ($file['error'])
		{
			throw new Exc(get_label('Unable to upload [0]. File is too big.', $src_filename));
		}

		$tmp_filename = $file['tmp_name'];
		if (!is_uploaded_file($tmp_filename))
		{
			throw new Exc(get_label('Failed to upload [0].', $src_filename));
		}

		$text = file_get_contents($tmp_filename);
		if ($text === false)
		{
			throw new Exc(get_label('Failed to read [0].', $src_filename));
		}

		// Told apart by what is in them rather than by their names: a name says nothing, and
		// these are handed over as .txt often enough. A DimTom file is json and so opens with a
		// brace, once whatever an editor may have put in front of it is out of the way; our own
		// sheet opens with a nickname, and whether its columns are separated by tabs or by
		// commas is seating_from_text()'s business, not this one's.
		//
		// The trimmed text is what the json reader is handed: a byte order mark in front of a
		// json file is not part of the json, and json_decode refuses the whole file over it.
		$start = ltrim($text, " \t\r\n\xEF\xBB\xBF");
		if (substr($start, 0, 1) == '{')
		{
			$this->import_dimtom_seating($start, $src_filename, $event_id, $club_id, $tournament_id,
				$misc_str, $event_players, $event_tables, $event_games, $event_round);
		}
		else
		{
			$this->import_text_seating($text, $event_id, $club_id, $tournament_id,
				$misc_str, $event_players, $event_tables, $event_games);
		}
	}

	// The name this went by while a DimTom file was the only kind there was.
	function import_dimtom_op()
	{
		$this->import_seating_op();
	}

	// The seating being imported against the round it is going into. The two can honestly differ -
	// a round set up for three tables and a sheet for four - and which of them is right is the
	// organizer's to say, so the first ask puts the question and stops there; the next one comes
	// back with update_event and moves the round to match. Returns false where the question has
	// been put and there is nothing more to do this time round.
	private function check_imported_dimensions($def, $event_id, &$event_players, &$event_tables, &$event_games)
	{
		if ($def->players == $event_players && $def->tables == $event_tables && $def->games == $event_games)
		{
			return true;
		}

		if (!get_optional_param('update_event', 0))
		{
			$changes = array();
			if ($def->players != $event_players) { $changes[] = get_label('Players [0] instead of [1]', $def->players, $event_players); }
			if ($def->tables  != $event_tables)  { $changes[] = get_label('Tables [0] instead of [1]',  $def->tables,  $event_tables); }
			if ($def->games   != $event_games)   { $changes[] = get_label('Rounds [0] instead of [1]',  $def->games,   $event_games); }
			$this->response['confirm'] = get_label('The seating you are importing does not match the round parameters. [0]. Do you want to apply it anyway?', implode('. ', $changes));
			return false;
		}

		Db::exec(get_label('event'), 'UPDATE events SET players = ?, tables = ?, games = ? WHERE id = ?',
			$def->players, $def->tables, $def->games, $event_id);
		$event_players = $def->players;
		$event_tables  = $def->tables;
		$event_games   = $def->games;
		return true;
	}

	private function import_dimtom_seating($text, $src_filename, $event_id, $club_id, $tournament_id,
		$misc_str, $event_players, $event_tables, $event_games, $event_round)
	{
		$dimtom = json_decode($text);
		if (is_null($dimtom))
		{
			throw new Exc(get_label('Invalid file [0].', $src_filename));
		}

		// --- 1. Parse DimTom seating ---
		$rounds = array();
		foreach ($dimtom->rounds as $r)
		{
			$round = array();
			for ($i = 0; $i < count($r->gameIds); ++$i)
			{
				$round[] = array_values((array)$dimtom->games[$r->gameIds[$i]]->players);
			}
			$rounds[] = $round;
		}

		// A DimTom file carries a list of its players, and a schedule made in DimTom itself
		// calls them Player_01 and up - names that are nobody here, which is why such a file
		// says only how the games are arranged and the site seats the registered players into
		// it. But the list can hold real nicknames: that is what seating_to_dimtom() writes into
		// it, so a seating exported from here, taken round through DimTom and brought back says
		// who sits where exactly as our own sheet does. Then it is read as one.
		$named_rows = $this->dimtom_named_rows($dimtom, $rounds, $event_id, $tournament_id, $misc_str);
		if (!is_null($named_rows))
		{
			$this->import_named_seating($named_rows, $event_id, $club_id, $tournament_id,
				$misc_str, $event_players, $event_tables, $event_games);
			return;
		}

		// --- 2. Validate seating dimensions against event ---
		$dimtomDef = new SeatingDef($rounds);
		// Refuse malformed input: games == 0 (unequal play / total seats not divisible by 10),
		// or tables * 10 > players (impossible - a player can occupy only one table per round).
		if ($dimtomDef->games <= 0 || $dimtomDef->tables * 10 > $dimtomDef->players)
		{
			throw new Exc(get_label('The imported seating is invalid: [0] players, [1] tables, [2] games per player.', $dimtomDef->players, $dimtomDef->tables, $dimtomDef->games));
		}
		if (!$this->check_imported_dimensions($dimtomDef, $event_id, $event_players, $event_tables, $event_games))
		{
			return;
		}

		// --- 3. Load registered players and classify pairs (after dimensions are finalised) ---
		list($reg_users, $restrictions, $welcome_pairs, $avoid_pairs, $team_size, $teams) =
			$this->load_reg_users_and_pairs($event_id, $tournament_id, $club_id, $event_players, $event_round);

		// --- 6. Normalize restrictions and renumber seating to canonical form ---
		$restrict_mapping = $dimtomDef->normalizeRestrictions();
		$hash = $dimtomDef->hash;
		$rounds = SeatingDef::applyMapping($rounds, $restrict_mapping);
		$rounds = $dimtomDef->renumberByDistribution($rounds);

		// --- 7. Store seating in seatings table if not present ---
		Db::begin();
		if (!(new DbQuery('SELECT 1 FROM seatings WHERE hash = ?', $hash))->next())
		{
			$ps = $dimtomDef->calculatePlayersScore($rounds);
			$ns = $dimtomDef->calculateNumbersScore($rounds);
			$ts = $dimtomDef->calculateTablesScore($rounds);
			Db::exec(get_label('seating'),
				'INSERT INTO seatings (hash, seating, players_score, numbers_score, tables_score,' .
				' players_state, numbers_state, tables_state) VALUES (?, ?, ?, ?, ?, "", "", "")',
				$hash, json_encode($rounds), $ps, $ns, $ts);
		}
		Db::commit();

		// --- 8. Build final mapping ---
		$final_mapping = $this->build_slot_mapping($rounds, $event_players, $restrict_mapping, $reg_users, $welcome_pairs, $avoid_pairs);

		// --- 9. Apply event-specific judge restrictions (not stored in seatings table) ---
		$table_restrictions = $this->build_judge_table_restrictions($tournament_id, $club_id, $event_tables, $final_mapping);
		if (!is_null($table_restrictions))
		{
			// An imported schedule is somebody's own arrangement. Its tables are put in the order
			// that keeps the rule, and it is not searched over the way a seating of ours is -
			// see seating_keep_from_tables() - because that would change who plays with whom.
			$rounds = $dimtomDef->applyTableRestrictions($rounds, $table_restrictions);
			if (seating_table_violations($rounds, $table_restrictions) > 0)
			{
				$this->setUserMessage(get_label('Some players you asked to separate from a referee still play some games at the table of that referee.'));
			}
		}

		$misc = is_null($misc_str) ? new stdClass() : json_decode($misc_str);
		if (is_null($misc)) { $misc = new stdClass(); }
		$this->assign_seating_to_event($event_id, $misc, $hash, $rounds, $final_mapping);
		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
	}

	// Our own sheet: ten lines to a game, a column to a table, a nickname in every cell. Nothing
	// here arranges anything - the file has already said who sits where, and that is the whole
	// point of being able to hand one back - so unlike the DimTom import it does not renumber
	// the seating, does not fit players to it and does not move a table to suit a judge.
	private function import_text_seating($text, $event_id, $club_id, $tournament_id,
		$misc_str, $event_players, $event_tables, $event_games)
	{
		// rows[game][table][seat], holding what each cell said. seating_from_text() has already
		// insisted on the shape of it and says which line is at fault where it is wrong.
		$rows = seating_from_text($text);
		$this->import_named_seating($rows, $event_id, $club_id, $tournament_id,
			$misc_str, $event_players, $event_tables, $event_games);
	}

	// A seating that says who sits where, whichever kind of file it came out of: our own sheet,
	// or a DimTom schedule whose list of players holds nicknames. rows[game][table][seat] holds
	// the name in each seat, and that is taken at its word - nothing here renumbers the seating,
	// fits players to it or moves a table to suit a judge, because the file has already said
	// where everybody sits and handing that back is the whole point of it.
	private function import_named_seating($rows, $event_id, $club_id, $tournament_id,
		$misc_str, $event_players, $event_tables, $event_games)
	{
		// Who the nicknames are, and then the sheet as places and a mapping - the two things
		// every seating is stored as. Both live beside the format in include/seating.php, so that
		// what writes a sheet and what reads one back are in one place.
		list($by_name, $ids) = seating_round_players($event_id, $tournament_id, $misc_str);
		list($rounds, $mapping, $unknown, $doubtful) =
			seating_places_from_names($rows, $by_name, $ids);

		if (!empty($unknown))
		{
			throw new Exc(get_label('Nobody playing this round is called [0].', implode(', ', $unknown)));
		}
		if (!empty($doubtful))
		{
			throw new Exc(get_label('More than one player of this round is called [0], so there is no telling which one the file means.', implode(', ', $doubtful)));
		}

		$def = new SeatingDef($rounds);
		if ($def->games <= 0 || $def->tables * 10 > $def->players)
		{
			throw new Exc(get_label('The imported seating is invalid: [0] players, [1] tables, [2] games per player.', $def->players, $def->tables, $def->games));
		}
		if (!$this->check_imported_dimensions($def, $event_id, $event_players, $event_tables, $event_games))
		{
			return;
		}

		// The arrangement itself is named in the seatings table the way every other seating is,
		// so that the optimizer and the version numbers downstream have something to talk about.
		// The pairs to keep apart and the teams are read from the tournament and offered to it
		// in this seating's own numbering - a seating cannot tell a teammate from somebody a
		// player merely never met.
		$user_to_index = array();
		foreach ($mapping as $slot => $user_id)
		{
			if ($user_id > 0)
			{
				$user_to_index[(int)$user_id] = (int)$slot;
			}
		}
		list($team_size, $teams_by_user) = is_null($tournament_id) ? array(1, array()) : tournament_teams($tournament_id);
		$pairs_by_user = get_tournament_separate_pairs(is_null($tournament_id) ? 0 : $tournament_id, $club_id);

		Db::begin();
		$stored = ensure_seating_existance($rounds, $team_size,
			teams_in_indexes($teams_by_user, $team_size, $user_to_index),
			restrictions_in_indexes($pairs_by_user, $user_to_index));
		if (is_null($stored->hash))
		{
			Db::rollback();
			// The one way past the checks above and into this: everybody is seated ten to a
			// table and nobody twice in a game, but they do not all play the same number of
			// games. A round is one arrangement over all its tables, and that is not one.
			throw new Exc(get_label('This seating does not work out: its players do not all play the same number of games.'));
		}
		Db::commit();

		$misc = is_null($misc_str) ? new stdClass() : json_decode($misc_str);
		if (is_null($misc)) { $misc = new stdClass(); }
		$this->assign_seating_to_event($event_id, $misc, $stored->hash, $rounds, $mapping);
		// Arranged by hand, as far as everything downstream is concerned: a sheet says who sits
		// where, and offering to replace it with a better version out of the seatings table
		// would throw away the very thing that was uploaded. See tournament_seating.php and the
		// seating tab in include/preparation.php.
		$misc->seating->manual = true;
		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
	}

	// The players of a DimTom file as a sheet of names - rows[game][table][seat] - or null where
	// the file names nobody this round knows, which is the ordinary case for a schedule made in
	// DimTom and the sign that the site should seat the players itself.
	//
	// The list is read as DimTom writes it, {"players":{"people":[{"id":0,"name":"..."}]}}, and
	// also as the bare list some files carry. A number with no name against it becomes the
	// #<number> that stands for a place nobody holds, the same as in our own sheet; a name that
	// matches nobody is left in the sheet to be refused by name further on, rather than quietly
	// seating somebody else.
	private function dimtom_named_rows($dimtom, $rounds, $event_id, $tournament_id, $misc_str)
	{
		$people = null;
		if (isset($dimtom->players->people) && is_array($dimtom->players->people))
		{
			$people = $dimtom->players->people;
		}
		else if (isset($dimtom->players) && is_array($dimtom->players))
		{
			$people = $dimtom->players;
		}
		if (is_null($people))
		{
			return NULL;
		}

		$names = array();
		foreach ($people as $i => $person)
		{
			$id = (is_object($person) && isset($person->id)) ? (int)$person->id : (int)$i;
			$name = (is_object($person) && isset($person->name)) ? trim((string)$person->name) : '';
			if ($name != '')
			{
				$names[$id] = $name;
			}
		}
		if (empty($names))
		{
			return NULL;
		}

		// Does the list name anybody playing this round at all? One name is enough to say that
		// the file means its names to be read; Player_01 and its like match nobody, and such a
		// file falls through to being arranged rather than obeyed.
		list($by_name, $ids) = seating_round_players($event_id, $tournament_id, $misc_str);
		$unknown = array();
		$doubtful = array();
		$found = 0;
		foreach ($names as $name)
		{
			if (seating_player_by_cell($name, $by_name, $ids, $unknown, $doubtful) > 0)
			{
				++$found;
			}
		}
		if ($found <= 0)
		{
			return NULL;
		}

		$rows = array();
		foreach ($rounds as $round)
		{
			$tables = array();
			foreach ($round as $table)
			{
				$seats = array();
				foreach ($table as $number)
				{
					$number = (int)$number;
					$seats[] = isset($names[$number]) ? $names[$number] : ('#' . ($number + 1));
				}
				$tables[] = $seats;
			}
			$rows[] = $tables;
		}
		return $rows;
	}

	function import_seating_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'Import seating for a round, either from https://dimtom.github.io/web_schedule or as the sheet of nicknames that seating_export.php hands out.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('file', 'Text file to be uploaded for multicast multipart/form-data. Either the json generated by https://dimtom.github.io/web_schedule, or a sheet of nicknames: one block per game, ten lines to a block - one for each number at the table - a column for each table, and a blank line between the blocks. The columns may be separated by tabs or by commas; which it is is read out of the file, and a cell holding a comma is quoted the way a spreadsheet quotes it. A seat nobody is registered for is written as #<number>. A DimTom file whose player list names players of this round is read the same way - everybody stays where the file puts them; one whose players are called Player_01 and up says only how the games are arranged, and the registered players are fitted to it.');
		$help->request_param('update_event', 'Optional. If 1, move the round players/tables/games to match the seating file instead of returning a confirmation request.');
		return $help;
	}

	function import_dimtom_op_help()
	{
		$help = new ApiHelp(PERMISSION_REFEREE, 'The old name of import_seating, from when a https://dimtom.github.io/web_schedule file was the only kind there was. It does the same thing and reads the same two formats.');
		$help->request_param('event_id', 'Event id.');
		$help->request_param('file', 'See import_seating.');
		$help->request_param('update_event', 'Optional. If 1, move the round players/tables/games to match the seating file instead of returning a confirmation request.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// refresh_table
	//-------------------------------------------------------------------------------------------------------
	function refresh_table_op()
	{
		$event_id = (int)get_required_param('event_id');
		list ($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $event_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_MANAGER | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $event_id, $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id = ?', $event_id);
	}
	
	function refresh_table_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_EVENT_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Delete the cached event table.');
		$help->request_param('event_id', 'Event id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// swap_seating_players
	//-------------------------------------------------------------------------------------------------------
	function swap_seating_players_op()
	{
		$event_id = (int)get_required_param('event_id');
		$user1_id = (int)get_required_param('user1_id');
		$user2_id = (int)get_required_param('user2_id');
		// 1-based, as the dialog and the seating pages number the games. 0 means every game.
		$game = (int)get_optional_param('game', 0);

		Db::begin();
		list($club_id, $tournament_id, $misc_str) = Db::record(get_label('event'),
			'SELECT club_id, tournament_id, misc FROM events WHERE id = ?', $event_id);
		check_permissions(
			PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$club_id, $event_id, $tournament_id);

		if (!is_null($misc_str))
		{
			$misc = json_decode($misc_str);
			if (!is_null($misc) && isset($misc->seating) && isset($misc->seating->mapping))
			{
				$mapping = (array)$misc->seating->mapping;
				$slot1 = -1;
				$slot2 = -1;
				foreach ($mapping as $slot => $uid)
				{
					// A mapping names a player either by id or by an object carrying one.
					$uid = is_object($uid) ? (isset($uid->id) ? (int)$uid->id : 0) : (int)$uid;
					if ($uid === $user1_id) $slot1 = $slot;
					if ($uid === $user2_id) $slot2 = $slot;
				}

				if ($game > 0 && $slot1 >= 0 && $slot2 >= 0)
				{
					$this->swap_in_one_game($misc, $event_id, $game, $slot1, $slot2);
				}
				else if ($game > 0)
				{
					// One of them is not in the seating at all, so there is no slot of theirs to move
					// about in a single game - and the mapping, which says who a slot is, says it
					// for the whole round. Taking somebody's place is therefore all or nothing.
					throw new Exc(get_label('A player who is not in this round\'s seating can only take somebody\'s place in every game of the round. To change one game only, change the player in the game itself.'));
				}
				else if ($slot1 >= 0 || $slot2 >= 0)
				{
					// Swapping the mapping exchanges the two players everywhere at once, which is
					// what the whole seating is: the rounds hold slots and the mapping says who
					// each slot is.
					//
					// With only one of them in it this is a substitution instead: whoever is not
					// playing this round takes the seat of the one who is, in every game of it.
					// Which of the two was named first does not matter - the dialog does not ask
					// anybody to put the substitute second, so it must not depend on that.
					if ($slot1 >= 0)
						$mapping[$slot1] = $user2_id;
					if ($slot2 >= 0)
						$mapping[$slot2] = $user1_id;
					$misc->seating->mapping = array_values($mapping);
					// Hand-arranged from here on. The version is kept - this copy really did come
					// from the seatings table at that point in its history - but nothing may now
					// offer to replace the seating, because replacing it would throw the edit
					// away. See show_seating_quality_bar() and tournament_preparation.php.
					$misc->seating->manual = true;
					Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
					// A swap can bring in somebody the seating did not name before - a substitute -
					// and the game screen can only show a player the event knows about. This is
					// also what puts them on the round's list of players.
					register_seating_players($event_id, $misc->seating->mapping);
				}
				else
				{
					// Neither of them plays this round, so there is no seat to put anybody in.
					// Said out loud: the dialog offers every player of the tournament, and
					// choosing two who are both sitting this round out used to do nothing at all.
					throw new Exc(get_label('Neither of these players is in the seating of this round.'));
				}
			}
		}
		Db::commit();
	}


	// Swaps two players inside one game of the round, optionally together with a plan of further
	// swaps that puts the seat number statistics back where they were.
	//
	// The plan comes from api/get/seating_swap_options.php, but nothing is taken on trust: the
	// seating may have moved on since it was worked out, and a plan is only worth applying if it
	// still does what it claims. So the tallies are taken before and after, and a plan that does
	// not leave both of them untouched is refused rather than written.
	//
	// Without a plan the swap is made as asked. That is allowed to cost the statistics - the
	// dialog says so and the organizer has agreed - but never a game: swapping somebody who sits
	// the game out with somebody who plays it would hand one of them a game and take one from the
	// other, and the seating's whole promise is that everybody plays the same number.
	private function swap_in_one_game($misc, $event_id, $game, $slot1, $slot2)
	{
		$rounds = json_decode(json_encode($misc->seating->rounds), true);
		if (!is_array($rounds) || $game < 1 || $game > count($rounds))
		{
			throw new Exc(get_label('Game [0] is not in this seating.', $game));
		}

		$players = count((array)$misc->seating->mapping);
		$slot_of = seating_slots_by_user($misc->seating->mapping);
		$plan = $this->read_swap_plan($slot_of);

		list($seats_before, $games_before) = $this->seating_tallies($rounds, $players);

		$pos = seating_seat_positions($rounds);
		$present1 = isset($pos[$game][$slot1]);
		$present2 = isset($pos[$game][$slot2]);
		if (!$present1 && !$present2)
		{
			throw new Exc(get_label('Neither of these players is in the seating of this round.'));
		}
		if ((!$present1 || !$present2) && empty($plan))
		{
			throw new Exc(get_label('Both players must play game [0] to be swapped in it. Swapping a player who sits it out with one who does not would change how many games they each play.', $game));
		}

		if (!$this->swap_in_game($rounds, $game, $slot1, $slot2))
		{
			throw new Exc(get_label('Neither of these players is in the seating of this round.'));
		}
		foreach ($plan as $step)
		{
			if (!$this->swap_in_game($rounds, $step['game'], $step['slot1'], $step['slot2']))
			{
				throw new Exc(get_label('The seating has changed since these swaps were worked out. Please try again.'));
			}
		}

		if (!empty($plan))
		{
			list($seats_after, $games_after) = $this->seating_tallies($rounds, $players);
			if ($seats_after !== $seats_before || $games_after !== $games_before)
			{
				throw new Exc(get_label('The seating has changed since these swaps were worked out. Please try again.'));
			}
		}
		else
		{
			// No plan, so the seat numbers are expected to move - but the games must not.
			list(, $games_after) = $this->seating_tallies($rounds, $players);
			if ($games_after !== $games_before)
			{
				throw new Exc(get_label('Both players must play game [0] to be swapped in it. Swapping a player who sits it out with one who does not would change how many games they each play.', $game));
			}
		}

		$misc->seating->rounds = $rounds;
		$misc->seating->manual = true;
		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
		register_seating_players($event_id, $misc->seating->mapping);
	}

	// The optional plan parameter: a JSON list of {game, user1_id, user2_id}, turned into slots.
	private function read_swap_plan($slot_of)
	{
		$raw = get_optional_param('plan', '');
		if (!is_string($raw) || trim($raw) === '')
		{
			return array();
		}
		$list = json_decode($raw, true);
		if (!is_array($list))
		{
			throw new Exc(get_label('Unknown [0]', 'plan'));
		}
		$plan = array();
		foreach ($list as $step)
		{
			if (!is_array($step) || !isset($step['game'], $step['user1_id'], $step['user2_id']))
			{
				throw new Exc(get_label('Unknown [0]', 'plan'));
			}
			$u1 = (int)$step['user1_id'];
			$u2 = (int)$step['user2_id'];
			if (!isset($slot_of[$u1]) || !isset($slot_of[$u2]))
			{
				throw new Exc(get_label('The seating has changed since these swaps were worked out. Please try again.'));
			}
			$plan[] = array(
				'game' => (int)$step['game'],
				'slot1' => $slot_of[$u1],
				'slot2' => $slot_of[$u2]);
		}
		return $plan;
	}

	private function swap_in_game(&$rounds, $game, $slot1, $slot2)
	{
		$at1 = null;
		$at2 = null;
		$round = isset($rounds[$game - 1]) ? $rounds[$game - 1] : null;
		if (!is_array($round))
		{
			return false;
		}
		foreach ($round as $t => $table)
		{
			if (!is_array($table)) { continue; }
			foreach ($table as $s => $slot)
			{
				if ((int)$slot === $slot1) { $at1 = array($t, $s); }
				if ((int)$slot === $slot2) { $at2 = array($t, $s); }
			}
		}
		if (!is_null($at1) && !is_null($at2))
		{
			$rounds[$game - 1][$at1[0]][$at1[1]] = $slot2;
			$rounds[$game - 1][$at2[0]][$at2[1]] = $slot1;
			return true;
		}
		if (!is_null($at1))
		{
			$rounds[$game - 1][$at1[0]][$at1[1]] = $slot2;
			return true;
		}
		if (!is_null($at2))
		{
			$rounds[$game - 1][$at2[0]][$at2[1]] = $slot1;
			return true;
		}
		return false;
	}

	// One count per player per seat number, and one game count per player - the two things a
	// compensated swap has to leave exactly as they were.
	private function seating_tallies($rounds, $players)
	{
		$seats = array_fill(0, $players * 10, 0);
		$games = array_fill(0, $players, 0);
		foreach ($rounds as $round)
		{
			if (!is_array($round)) { continue; }
			foreach ($round as $table)
			{
				if (!is_array($table)) { continue; }
				foreach ($table as $s => $slot)
				{
					$slot = (int)$slot;
					if ($slot < 0 || $slot >= $players) { continue; }
					if ($s < 10) { ++$seats[$slot * 10 + $s]; }
					++$games[$slot];
				}
			}
		}
		return array($seats, $games);
	}


	function swap_seating_players_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER,
			'Swap two players in the seating of a round. When only one of them is in it, the other takes their seat in every game of the round instead - a substitution - and is registered on the event. The order the two are named in does not matter.');
		$help->request_param('event_id', 'The event (round) id.');
		$help->request_param('user1_id', 'First user id.');
		$help->request_param('user2_id', 'Second user id.');
		$help->request_param('game', 'Swap their seats in this game only, numbered from 1. Both must play it. 0 or missing swaps them in every game.', 'every game.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// swap_seating_games
	//-------------------------------------------------------------------------------------------------------
	function swap_seating_games_op()
	{
		$event_id = (int)get_required_param('event_id');
		// 1-based, the way the dialog and the seating pages number the games.
		$game1 = (int)get_required_param('game1');
		$game2 = (int)get_required_param('game2');

		Db::begin();
		list($club_id, $tournament_id, $misc_str) = Db::record(get_label('event'),
			'SELECT club_id, tournament_id, misc FROM events WHERE id = ?', $event_id);
		check_permissions(
			PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$club_id, $event_id, $tournament_id);

		$misc = is_null($misc_str) ? null : json_decode($misc_str);
		if (is_null($misc) || !isset($misc->seating->rounds) || !is_array($misc->seating->rounds))
		{
			throw new Exc(get_label('Seating is not generated for this round'));
		}

		$rounds = $misc->seating->rounds;
		$count = count($rounds);
		foreach (array($game1, $game2) as $g)
		{
			if ($g < 1 || $g > $count)
			{
				throw new Exc(get_label('Game [0] is not in this seating.', $g));
			}
		}
		if ($game1 == $game2)
		{
			throw new Exc(get_label('Games must be different.'));
		}

		// Nothing about who sits with whom changes - a game is a whole round across every table,
		// so moving two of them around each other leaves every pairing, every seat number and
		// every player's number of games exactly as they were. Only the order they are played in
		// changes, which is the point.
		$tmp = $misc->seating->rounds[$game1 - 1];
		$misc->seating->rounds[$game1 - 1] = $misc->seating->rounds[$game2 - 1];
		$misc->seating->rounds[$game2 - 1] = $tmp;

		// Hand-arranged now, so nothing may offer to replace the seating: taking an improved
		// version would put the games back in the order they came in. See
		// show_seating_quality_bar() and include/preparation.php.
		$misc->seating->manual = true;

		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
		Db::commit();
	}

	function swap_seating_games_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER,
			'Swap two games of a round\'s seating, so they are played in each other\'s order. Who sits with whom is unaffected; only the order changes.');
		$help->request_param('event_id', 'The event (round) id.');
		$help->request_param('game1', 'First game, numbered from 1.');
		$help->request_param('game2', 'Second game, numbered from 1.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// swap_seating_tables
	//-------------------------------------------------------------------------------------------------------
	function swap_seating_tables_op()
	{
		$event_id = (int)get_required_param('event_id');
		// 1-based, the way the dialog and the seating pages number the tables.
		$table1 = (int)get_required_param('table1');
		$table2 = (int)get_required_param('table2');
		// 0 - in every game; otherwise the one game, numbered from 1, the tables are swapped in.
		$game = (int)get_optional_param('game', 0);

		Db::begin();
		list($club_id, $tournament_id, $misc_str) = Db::record(get_label('event'),
			'SELECT club_id, tournament_id, misc FROM events WHERE id = ?', $event_id);
		check_permissions(
			PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$club_id, $event_id, $tournament_id);

		$misc = is_null($misc_str) ? null : json_decode($misc_str);
		if (is_null($misc) || !isset($misc->seating->rounds) || !is_array($misc->seating->rounds) || !count($misc->seating->rounds))
		{
			throw new Exc(get_label('Seating is not generated for this round'));
		}

		if ($table1 == $table2)
		{
			throw new Exc(get_label('Tables must be different.'));
		}

		// A few seatings do not run the same number of tables throughout - the last game of two
		// tables played on one, say. The tables are swapped in the games that have both of them;
		// a game that has only one keeps it where it is, since a table cannot be moved into a
		// game without leaving a hole in front of it. Each table has to be in some game, though.
		$max_count = 0;
		foreach ($misc->seating->rounds as $round)
		{
			$max_count = max($max_count, is_array($round) ? count($round) : 0);
		}
		foreach (array($table1, $table2) as $t)
		{
			if ($t < 1 || $t > $max_count)
			{
				throw new Exc(get_label('Unknown [0]', get_label('table') . ' ' . $t));
			}
		}
		if ($game != 0)
		{
			if ($game < 1 || $game > count($misc->seating->rounds))
			{
				throw new Exc(get_label('Game [0] is not in this seating.', $game));
			}
			$round = $misc->seating->rounds[$game - 1];
			$count = is_array($round) ? count($round) : 0;
			foreach (array($table1, $table2) as $t)
			{
				if ($t > $count)
				{
					throw new Exc(get_label('There is no table [0] in game [1].', $t, $game));
				}
			}
		}

		// Done in every game, this is a relabelling: the same ten people still sit down together,
		// each on the same seat number, so who meets whom and how often is untouched. Even the
		// tables score is the same, since it measures how evenly a player is spread over the
		// tables and that is symmetric in them. What changes is which table a group is called to.
		// Done in one game, who meets whom and the seat numbers are still untouched; only how
		// evenly the players are spread over the tables may change.
		foreach ($misc->seating->rounds as $i => $round)
		{
			if (($game != 0 && $i != $game - 1) || !is_array($round) || count($round) < max($table1, $table2))
			{
				continue;
			}
			$tmp = $misc->seating->rounds[$i][$table1 - 1];
			$misc->seating->rounds[$i][$table1 - 1] = $misc->seating->rounds[$i][$table2 - 1];
			$misc->seating->rounds[$i][$table2 - 1] = $tmp;
		}

		// Hand-arranged now, so nothing may offer to replace the seating: taking an improved
		// version would put the tables back. See show_seating_quality_bar() and
		// include/preparation.php.
		$misc->seating->manual = true;

		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', json_encode($misc), $event_id);
		Db::commit();
	}

	function swap_seating_tables_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER,
			'Swap two tables of a round\'s seating, in every game that has both of them. Who sits with whom and on which seat is unaffected; only the table a group is called to changes.');
		$help->request_param('event_id', 'The event (round) id.');
		$help->request_param('table1', 'First table, numbered from 1.');
		$help->request_param('table2', 'Second table, numbered from 1.');
		$help->request_param('game', 'Swap them in this game only, numbered from 1. 0 or missing swaps them in every game that has both of them.', 'every game.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// clear_seating
	//-------------------------------------------------------------------------------------------------------
	function clear_seating_op()
	{
		$event_id = (int)get_required_param('event_id');

		Db::begin();
		list($club_id, $tournament_id, $misc_str) = Db::record(get_label('event'),
			'SELECT club_id, tournament_id, misc FROM events WHERE id = ?', $event_id);
		check_permissions(
			PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$club_id, $event_id, $tournament_id);

		if (!is_null($misc_str))
		{
			$misc = json_decode($misc_str);
			if (!is_null($misc) && isset($misc->seating))
			{
				unset($misc->seating);
				Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
			}
		}
		Db::commit();
	}

	function clear_seating_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Remove seating for a tournament round.');
		$help->request_param('event_id', 'The event (round) to remove seating for.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// assign_seating_to_event — shared helper used by set_seating_op and import_dimtom_op
	//-------------------------------------------------------------------------------------------------------
	private function assign_seating_to_event($event_id, $misc, $hash, $seating, $mapping)
	{
		// The version is noted so that the round is offered the seating again once it has been
		// bettered - see seating_version() in include/seating.php.
		$version = seating_version($hash);
		if (is_null($version))
		{
			throw new Exc(get_label('Unknown [0]', get_label('seating')));
		}
		$misc->seating          = new stdClass();
		$misc->seating->hash    = $hash;
		$misc->seating->version = $version->version;
		$misc->seating->rounds  = $seating;
		$misc->seating->mapping = $mapping;

		// The games read their players out of the seating, but the game screen can only show a
		// player the event knows about - an unregistered one leaves the seat looking empty and
		// the moderator retypes a seating that was already there. So the seating brings its
		// players onto the event with it.
		register_seating_players($event_id, $mapping);
	}

	//-------------------------------------------------------------------------------------------------------
	// load_reg_users_and_pairs — loads registered players with distances and classifies tournament pairs.
	// Returns [$reg_users, $restrictions, $welcome_pairs, $avoid_pairs].
	//-------------------------------------------------------------------------------------------------------
	private function load_reg_users_and_pairs($event_id, $tournament_id, $club_id, $event_players, $event_round)
	{
		global $_lang;

		list($t_lat, $t_lon) = Db::record(get_label('event'),
			'SELECT a.lat, a.lon FROM events e JOIN addresses a ON a.id = e.address_id WHERE e.id = ?',
			$event_id);

		$reg_users       = array();
		$user_to_reg_idx = array();
		$q = null;
		if (is_null($tournament_id))
		{
			$q = new DbQuery(
				'SELECT er.user_id, c.lat, c.lon, u.rating' .
				' FROM event_regs er' .
				' JOIN users u ON u.id = er.user_id' .
				' LEFT JOIN cities c ON c.id = u.city_id' .
				' WHERE er.event_id = ? AND er.coming_odds > 0' .
				// The position in this list is the player's number in the seating restrictions,
				// and the seating hash is derived from those numbers, so the order has to be
				// reproducible. coming_odds alone leaves most rows tied (and decides which ones
				// the LIMIT keeps), which made an unchanged set of rules hash differently from
				// one run to the next and pile up seatings rows. user_id breaks every tie.
				' ORDER BY er.coming_odds DESC, er.user_id' .
				' LIMIT ' . $event_players,
				$event_id);
		}
		else if ($event_round > 0)
		{
			// Playoff round: compute live standings and take top players
			list($t_flags, $t_scoring_id, $t_scoring_ver, $t_normalizer_id, $t_normalizer_ver, $t_scoring_options, $t_team_size) =
				Db::record(get_label('tournament'),
					'SELECT flags, scoring_id, scoring_version, normalizer_id, normalizer_version, scoring_options, team_size FROM tournaments WHERE id = ?',
					$tournament_id);

			list($scoring_json) = Db::record(get_label('scoring'),
				'SELECT scoring FROM scoring_versions WHERE scoring_id = ? AND version = ?',
				$t_scoring_id, $t_scoring_ver);
			$t_scoring = json_decode($scoring_json);
			$t_scoring->id      = (int)$t_scoring_id;
			$t_scoring->version = (int)$t_scoring_ver;

			$t_normalizer = new stdClass();
			$t_normalizer->id      = (int)$t_normalizer_id;
			$t_normalizer->version = (int)$t_normalizer_ver;
			if ($t_normalizer_id > 0)
			{
				list($normalizer_json) = Db::record(get_label('normalizer'),
					'SELECT normalizer FROM normalizer_versions WHERE normalizer_id = ? AND version = ?',
					$t_normalizer_id, $t_normalizer_ver);
				$normalizer_data = json_decode($normalizer_json);
				foreach ($normalizer_data as $key => $value)
				{
					$t_normalizer->$key = $value;
				}
			}

			$t_options = json_decode($t_scoring_options);

			if ((int)$t_team_size > 1)
			{
				// Team tournament playoff: rank teams, then take top players from each team.
				// players_per_team = tables; teams_count = players / tables.
				list($event_tables) = Db::record(get_label('event'), 'SELECT tables FROM events WHERE id = ?', $event_id);
				$event_tables    = (int)$event_tables;
				$players_per_team = $event_tables;
				$teams_count      = $event_tables > 0 ? (int)floor($event_players / $event_tables) : 0;

				$ranked_teams = tournament_scores(
					$tournament_id, (int)$t_flags, null,
					SCORING_LOD_TEAMS | SCORING_LOD_PER_GROUP, $t_scoring, $t_normalizer, $t_options);

				$selected_teams = 0;
				foreach ($ranked_teams as $team)
				{
					if ($selected_teams >= $teams_count) { break; }
					$team_player_count = 0;
					foreach ($team->players as $player)
					{
						if ($team_player_count >= $players_per_team) { break; }
						$u = new stdClass();
						$u->user_id  = (int)$player->id;
						$u->lat      = isset($player->lat) ? (float)$player->lat : null;
						$u->lon      = isset($player->lon) ? (float)$player->lon : null;
						$u->rating   = 0.0;
						$u->distance = 0.0;
						$user_to_reg_idx[$u->user_id] = count($reg_users);
						$reg_users[] = $u;
						++$team_player_count;
					}
					++$selected_teams;
				}
			}
			else
			{
				$ranked = tournament_scores(
					$tournament_id, (int)$t_flags, null,
					SCORING_LOD_PER_GROUP, $t_scoring, $t_normalizer, $t_options);

				$count = 0;
				foreach ($ranked as $player)
				{
					if ($count >= $event_players) { break; }
					$u = new stdClass();
					$u->user_id  = (int)$player->id;
					$u->lat      = isset($player->lat) ? (float)$player->lat : null;
					$u->lon      = isset($player->lon) ? (float)$player->lon : null;
					$u->rating   = 0.0;
					$u->distance = 0.0;
					$user_to_reg_idx[$u->user_id] = count($reg_users);
					$reg_users[] = $u;
					++$count;
				}
			}

			// Load tournament-specific ratings
			$ids = '';
			$delim = '';
			foreach ($reg_users as $u)
			{
				$ids .= $delim . $u->user_id;
				$delim = ',';
			}
			if ($ids !== '')
			{
				$q_r = new DbQuery(
					'SELECT user_id, rating FROM tournament_regs WHERE tournament_id = ? AND user_id IN (' . $ids . ')',
					$tournament_id);
				while ($r = $q_r->next())
				{
					$uid = (int)$r[0];
					if (isset($user_to_reg_idx[$uid]))
					{
						$reg_users[$user_to_reg_idx[$uid]]->rating = (float)$r[1];
					}
				}
			}
		}
		else
		{
			// Main round (round = 0): use accepted tournament registrations
			$q = new DbQuery(
				'SELECT tr.user_id, c.lat, c.lon, tr.rating' .
				' FROM tournament_regs tr' .
				' LEFT JOIN cities c ON c.id = tr.city_id' .
				' WHERE tr.tournament_id = ? AND (tr.flags & ?) <> 0 AND (tr.flags & ?) = 0' .
				// reg_order is 0 for nearly every registration, so on its own it is no ordering
				// at all: the rows came back in whatever order the storage happened to give,
				// which shifts on any write to the table. Since the position in this list is the
				// player's number in the seating restrictions, that renumbered everyone and
				// produced a brand new seating hash for an unchanged tournament.
				' ORDER BY tr.reg_order, tr.user_id' .
				' LIMIT ' . $event_players,
				$tournament_id, USER_PERM_PLAYER, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
		}
		if (!is_null($q))
		{
			while ($row = $q->next())
			{
				$u = new stdClass();
				$u->user_id  = (int)$row[0];
				$u->lat      = isset($row[1]) ? (float)$row[1] : null;
				$u->lon      = isset($row[2]) ? (float)$row[2] : null;
				$u->rating   = (float)$row[3];
				$u->distance = 0.0;
				$user_to_reg_idx[$u->user_id] = count($reg_users);
				$reg_users[] = $u;
			}
		}

		foreach ($reg_users as $u)
		{
			if (!is_null($u->lat) && !is_null($u->lon) && !is_null($t_lat) && !is_null($t_lon))
			{
				$u->distance = get_distance($u->lat, $u->lon, (float)$t_lat, (float)$t_lon, GEO_KILOMETERS);
			}
		}

		$pairs         = is_null($tournament_id) ? array() : get_tournament_pairs($tournament_id, $club_id, $_lang, true);
		$restrictions  = array();
		$welcome_pairs = array();
		$avoid_pairs   = array();
		foreach ($pairs as $pair)
		{
			if (!isset($user_to_reg_idx[$pair->user1_id]) ||
				!isset($user_to_reg_idx[$pair->user2_id]))
			{
				continue;
			}
			$idx1 = $user_to_reg_idx[$pair->user1_id];
			$idx2 = $user_to_reg_idx[$pair->user2_id];
			if ($pair->policy == PAIR_POLICY_SEPARATE)
			{
				$restrictions[] = array($idx1, $idx2);
			}
			else if ($pair->policy == PAIR_POLICY_WELCOME)
			{
				$welcome_pairs[] = array($idx1, $idx2);
			}
			else if ($pair->policy == PAIR_POLICY_AVOID)
			{
				$avoid_pairs[] = array($idx1, $idx2);
			}
		}

		// For team tournaments the teammates must not share a table. That used to be written out
		// here as one restriction per pair of teammates, which made a long list - thirty pairs
		// for ten teams of three - that the seating hash then had to spell out in full and often
		// could not fit. The teams are handed back instead: SeatingDef records only the team
		// size in the hash and generates the same pairs from it, so the seating is unchanged and
		// the hash stays short.
		$team_size = 1;
		$teams = array();
		if (!is_null($tournament_id))
		{
			list($declared_size) = Db::record(get_label('tournament'), 'SELECT team_size FROM tournaments WHERE id = ?', $tournament_id);
			$declared_size = (int)$declared_size;
			if ($declared_size > 1)
			{
				$team_size = $declared_size;
				$by_team = array();
				$q_teams = new DbQuery(
					'SELECT user_id, team_id FROM tournament_regs'.
					' WHERE tournament_id = ? AND team_id IS NOT NULL AND (flags & ?) <> 0 AND (flags & ?) = 0'.
					// Reproducible order, so the same teams always fill the same seats.
					' ORDER BY team_id, reg_order, user_id',
					$tournament_id, USER_PERM_PLAYER, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
				while ($r = $q_teams->next())
				{
					$by_team[(int)$r[1]][] = (int)$r[0];
				}
				ksort($by_team);
				$teams = array_values($by_team);
			}
		}

		return array($reg_users, $restrictions, $welcome_pairs, $avoid_pairs, $team_size, $teams);
	}

	//-------------------------------------------------------------------------------------------------------
	// build_slot_mapping — assigns registered users to seating slots.
	// Same algorithm as set_seating_op: restricted pairs first, then welcome/avoid, then by distance+rating.
	// Returns $final_mapping [seating_slot => user_id].
	//-------------------------------------------------------------------------------------------------------
	private function build_slot_mapping($seating, $event_players, $restrict_mapping, $reg_users, $welcome_pairs, $avoid_pairs)
	{
		$num_regs          = count($reg_users);
		$final_mapping     = array_fill(0, $event_players, 0);
		$assigned_slots    = array_fill(0, $event_players, false);
		$assigned_reg_idxs = $num_regs > 0 ? array_fill(0, $num_regs, false) : array();
		// Slot each registered player ended up in, so a welcome/avoid rule can still be applied
		// relative to a partner that was already pinned down by a separate-pair restriction.
		$reg_slot          = $num_regs > 0 ? array_fill(0, $num_regs, -1) : array();

		foreach ($restrict_mapping as $reg_idx => $slot)
		{
			// A team seating maps every position, not just the players named in a restriction,
			// so there can be positions here that nobody registered for. Leave those empty.
			if (!isset($reg_users[$reg_idx]) || !isset($final_mapping[$slot]))
			{
				continue;
			}
			$final_mapping[$slot]        = $reg_users[$reg_idx]->user_id;
			$assigned_slots[$slot]       = true;
			$assigned_reg_idxs[$reg_idx] = true;
			$reg_slot[$reg_idx]          = $slot;
		}

		if (!empty($welcome_pairs) || !empty($avoid_pairs))
		{
			$meetings = array();
			foreach ($seating as $round)
			{
				foreach ($round as $table)
				{
					$n = count($table);
					for ($a = 0; $a < $n; ++$a)
					{
						for ($b = $a + 1; $b < $n; ++$b)
						{
							$sa = (int)$table[$a];
							$sb = (int)$table[$b];
							if (!isset($meetings[$sa][$sb])) { $meetings[$sa][$sb] = 0; }
							if (!isset($meetings[$sb][$sa])) { $meetings[$sb][$sa] = 0; }
							++$meetings[$sa][$sb];
							++$meetings[$sb][$sa];
						}
					}
				}
			}

			$pick_slot_pair = function($want_max)
				use (&$assigned_slots, &$meetings, $event_players)
			{
				$best_s1   = -1;
				$best_s2   = -1;
				$best_freq = $want_max ? -1 : PHP_INT_MAX;
				for ($s1 = 0; $s1 < $event_players; ++$s1)
				{
					if ($assigned_slots[$s1]) { continue; }
					for ($s2 = $s1 + 1; $s2 < $event_players; ++$s2)
					{
						if ($assigned_slots[$s2]) { continue; }
						$freq = isset($meetings[$s1][$s2]) ? $meetings[$s1][$s2] : 0;
						if ($want_max ? ($freq > $best_freq) : ($freq < $best_freq))
						{
							$best_freq = $freq;
							$best_s1   = $s1;
							$best_s2   = $s2;
						}
					}
				}
				return array($best_s1, $best_s2);
			};

			// Free slot that shares the fewest games with $slot (the most when $want_max).
			$pick_slot_for = function($slot, $want_max)
				use (&$assigned_slots, &$meetings, $event_players)
			{
				$best_s    = -1;
				$best_freq = $want_max ? -1 : PHP_INT_MAX;
				for ($s = 0; $s < $event_players; ++$s)
				{
					if ($assigned_slots[$s]) { continue; }
					$freq = isset($meetings[$slot][$s]) ? $meetings[$slot][$s] : 0;
					if ($want_max ? ($freq > $best_freq) : ($freq < $best_freq))
					{
						$best_freq = $freq;
						$best_s    = $s;
					}
				}
				return $best_s;
			};

			// Welcome pairs first so they get the pick of the slots, then avoid pairs.
			foreach (array(array($welcome_pairs, true), array($avoid_pairs, false)) as $kind)
			{
				list($kind_pairs, $want_max) = $kind;
				foreach ($kind_pairs as $up)
				{
					list($ri1, $ri2) = $up;
					$placed1 = $assigned_reg_idxs[$ri1];
					$placed2 = $assigned_reg_idxs[$ri2];

					// Both already pinned by separate-pair restrictions: their slots are fixed
					// and nothing here can change how often they meet.
					if ($placed1 && $placed2) { continue; }

					if (!$placed1 && !$placed2)
					{
						list($s1, $s2) = $pick_slot_pair($want_max);
						if ($s1 < 0) { continue; }
						$final_mapping[$s1]      = $reg_users[$ri1]->user_id;
						$final_mapping[$s2]      = $reg_users[$ri2]->user_id;
						$assigned_slots[$s1]     = true;
						$assigned_slots[$s2]     = true;
						$reg_slot[$ri1]          = $s1;
						$reg_slot[$ri2]          = $s2;
						$assigned_reg_idxs[$ri1] = true;
						$assigned_reg_idxs[$ri2] = true;
						continue;
					}

					// Exactly one of them already has a slot, normally because a separate-pair
					// restriction pinned them there. That slot is a hard constraint, so keep it
					// and place the partner in the free slot that meets it least (avoid) or most
					// (welcome), instead of dropping the rule for this pair entirely.
					$fixed_ri   = $placed1 ? $ri1 : $ri2;
					$free_ri    = $placed1 ? $ri2 : $ri1;
					$fixed_slot = $reg_slot[$fixed_ri];
					if ($fixed_slot < 0) { continue; }
					$s = $pick_slot_for($fixed_slot, $want_max);
					if ($s < 0) { continue; }
					$final_mapping[$s]           = $reg_users[$free_ri]->user_id;
					$assigned_slots[$s]          = true;
					$reg_slot[$free_ri]          = $s;
					$assigned_reg_idxs[$free_ri] = true;
				}
			}
		}

		$remaining_reg   = array();
		$remaining_slots = array();
		for ($i = 0; $i < $num_regs; ++$i)
		{
			if (!$assigned_reg_idxs[$i]) { $remaining_reg[] = $i; }
		}
		for ($s = 0; $s < $event_players; ++$s)
		{
			if (!$assigned_slots[$s]) { $remaining_slots[] = $s; }
		}

		$distance_group = function($km)
		{
			if ($km < 100)  { return 1; }
			if ($km < 1000) { return 2; }
			if ($km < 5000) { return 3; }
			return 4;
		};
		usort($remaining_reg, function($a, $b) use ($reg_users, $distance_group)
		{
			$ga = $distance_group($reg_users[$a]->distance);
			$gb = $distance_group($reg_users[$b]->distance);
			if ($ga !== $gb) { return $gb - $ga; }
			$diff = $reg_users[$b]->rating - $reg_users[$a]->rating;
			return $diff > 0 ? 1 : ($diff < 0 ? -1 : 0);
		});

		$n = count($remaining_reg);
		for ($i = 0; $i < $n; ++$i)
		{
			$slot    = $remaining_slots[$i];
			$reg_idx = $remaining_reg[$i];
			$final_mapping[$slot] = $reg_users[$reg_idx]->user_id;
		}

		return $final_mapping;
	}

	//-------------------------------------------------------------------------------------------------------
	// build_judge_table_restrictions — builds per-table slot restrictions from referee/player pairs.
	// Referees are assigned to tables in reg_order: referee[0] → table 0, referee[1] → table 1, …
	// Returns array indexed by table number where each value is an array of forbidden slot indices,
	// or null if there are no judge restrictions at all.
	//-------------------------------------------------------------------------------------------------------
	private function build_judge_table_restrictions($tournament_id, $club_id, $event_tables, $final_mapping)
	{
		global $_lang;

		if (is_null($tournament_id)) { return null; }

		// Load accepted referees ordered by registration order.
		$referees = array();
		$q = new DbQuery(
			'SELECT tr.user_id FROM tournament_regs tr' .
			' WHERE tr.tournament_id = ? AND (tr.flags & ?) <> 0 AND (tr.flags & ?) = 0' .
			// reg_order is 0 for nearly every registration; add user_id so referees are assigned
			// to tables in a reproducible order rather than in storage order.
			' ORDER BY tr.reg_order ASC, tr.user_id ASC',
			$tournament_id, USER_PERM_REFEREE, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
		while ($row = $q->next())
		{
			$referees[] = (int)$row[0];
		}

		if (empty($referees)) { return null; }

		// Map referee_user_id → table_index (only up to $event_tables).
		$referee_to_table = array();
		for ($i = 0; $i < min(count($referees), $event_tables); $i++)
		{
			$referee_to_table[$referees[$i]] = $i;
		}

		// Invert $final_mapping to user_id → slot.
		$user_to_slot = array();
		foreach ($final_mapping as $slot => $user_id)
		{
			if ($user_id) { $user_to_slot[$user_id] = $slot; }
		}

		// Find SEPARATE pairs where one side is a referee and the other is a seated player.
		$pairs = get_tournament_pairs($tournament_id, $club_id, $_lang, true);

		$table_restrictions = array_fill(0, $event_tables, null);
		foreach ($pairs as $pair)
		{
			if ($pair->policy != PAIR_POLICY_SEPARATE) { continue; }

			$ref_id    = null;
			$player_id = null;
			if (isset($referee_to_table[$pair->user1_id]) && isset($user_to_slot[$pair->user2_id]))
			{
				$ref_id    = $pair->user1_id;
				$player_id = $pair->user2_id;
			}
			else if (isset($referee_to_table[$pair->user2_id]) && isset($user_to_slot[$pair->user1_id]))
			{
				$ref_id    = $pair->user2_id;
				$player_id = $pair->user1_id;
			}
			if (is_null($ref_id)) { continue; }

			$table_idx = $referee_to_table[$ref_id];
			$slot      = $user_to_slot[$player_id];
			if (is_null($table_restrictions[$table_idx]))
			{
				$table_restrictions[$table_idx] = array();
			}
			$table_restrictions[$table_idx][] = $slot;
		}

		// Return null when nothing was found (avoids needless processing).
		foreach ($table_restrictions as $r)
		{
			if (!empty($r)) { return $table_restrictions; }
		}
		return null;
	}

	// Turns teams of user ids into teams of registration positions, which is what a seating
	// works in. Only teams that field exactly $team_size registered players are returned: a
	// team short of a player cannot fill a block, and one with more than that has substitutes,
	// who share their team's seats rather than taking seats of their own.
	private function teamsAsRegIndexes($teams, $reg_users, $team_size)
	{
		if ($team_size <= 1)
		{
			return array();
		}

		$user_to_slot = array();
		foreach ($reg_users as $slot => $u)
		{
			$user_to_slot[$u->user_id] = $slot;
		}

		$result = array();
		foreach ($teams as $members)
		{
			$seated = array();
			foreach ($members as $user_id)
			{
				if (isset($user_to_slot[$user_id]))
				{
					$seated[] = $user_to_slot[$user_id];
				}
			}
			if (count($seated) == $team_size)
			{
				$result[] = $seated;
			}
		}
		return $result;
	}

	// Writes the teammate pairs out as ordinary restrictions, the way they were handled before
	// the team size became part of the seating hash. Used when the field does not divide into
	// whole teams, where the hash's positional form - teams as blocks of equal size - cannot
	// describe the teams truthfully.
	private function addTeamPairsAsRestrictions(&$restrictions, $teams, $reg_users)
	{
		$user_to_slot = array();
		foreach ($reg_users as $slot => $u)
		{
			$user_to_slot[$u->user_id] = $slot;
		}

		foreach ($teams as $members)
		{
			$seated = array();
			foreach ($members as $user_id)
			{
				if (isset($user_to_slot[$user_id]))
				{
					$seated[] = $user_to_slot[$user_id];
				}
			}
			$n = count($seated);
			for ($a = 0; $a < $n - 1; ++$a)
			{
				for ($b = $a + 1; $b < $n; ++$b)
				{
					$restrictions[] = array($seated[$a], $seated[$b]);
				}
			}
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// set_seating
	//-------------------------------------------------------------------------------------------------------
	function set_seating_op()
	{
		$event_id = (int)get_required_param('event_id');

		// --- 1. Load event ---
		list($club_id, $tournament_id, $misc_str, $event_players, $event_tables, $event_games, $event_round) =
			Db::record(get_label('event'),
				'SELECT club_id, tournament_id, misc, players, tables, games, round FROM events WHERE id = ?',
				$event_id);
		check_permissions(
			PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER |
			PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE,
			$club_id, $event_id, $tournament_id);

		$event_players = (int)$event_players;
		$event_tables  = (int)$event_tables;
		$event_games   = (int)$event_games;
		$event_round   = (int)$event_round;

		// Nothing can be seated until somebody has said what there is to seat. Asked here
		// rather than left to the generator: it would fail too, but on its own terms - the
		// person pressing the button wants to be told to fill the scheme in.
		if ($event_players < 10 || $event_tables < 1 || $event_games < 1)
		{
			throw new Exc(get_label('Fill in the scheme first: how many play, at how many tables, and how many games each of them plays.'));
		}

		// Reject configurations that cannot exist (more table-seats per round than players).
		if ($event_tables * 10 > $event_players)
		{
			throw new Exc(get_label('[0] players cannot be seated at [1] tables.', $event_players, $event_tables));
		}

		// --- 2. Load registered players and classify pairs ---
		list($reg_users, $restrictions, $welcome_pairs, $avoid_pairs, $team_size, $teams) =
			$this->load_reg_users_and_pairs($event_id, $tournament_id, $club_id, $event_players, $event_round);

		// A "separate these players" rule can be impossible to honour. With a single table
		// everybody seated in a round meets everybody else, so two players who each play
		// $event_games of the rounds must share some of them (see SeatingDef::forced_meetings).
		// Baking such a rule into the seating only produces a seating that breaks it, plus a
		// canonical row the optimizer can never improve. Instead drop the offending rules one
		// pair at a time, re-checking after each, and hand them to the much weaker "minimize
		// games together" rule, which build_slot_mapping() honours as well as the maths allows.
		//
		// The check depends only on the configuration, so when it fails every pair is equally
		// impossible and the loop drains them all. It is written as a loop so that a finer check
		// added later keeps as many of the original rules as it can.
		$forced_meetings = SeatingDef::forced_meetings($event_players, $event_tables, $event_games);
		$downgraded_pairs = 0;
		while (!empty($restrictions) &&
			SeatingDef::forced_meetings($event_players, $event_tables, $event_games) > 0)
		{
			$avoid_pairs[] = array_pop($restrictions);
			++$downgraded_pairs;
		}
		if ($downgraded_pairs > 0)
		{
			$this->setUserMessage(get_label(
				'Some players you asked to separate cannot be separated: with one table they are forced to share at least [0] games. They have been seated so that they share as few games as possible.',
				$forced_meetings));
		}

		// --- 3. Build SeatingDef, normalize restrictions ---
		// Teams are given as user ids; the seating works in registration positions.
		$team_slots = $this->teamsAsRegIndexes($teams, $reg_users, $team_size);
		// The hash puts teams on equal consecutive blocks, which only describes the truth when
		// the whole field divides into teams of exactly that size. Where it does not - a team
		// short of a player, or more teams than the field holds - fall back to an individual
		// seating and write the teammate pairs out one by one, as it worked before team sizes
		// were recorded at all.
		if ($team_size > 1 && count($team_slots) * $team_size != $event_players)
		{
			$this->addTeamPairsAsRestrictions($restrictions, $teams, $reg_users);
			$team_size = 1;
			$team_slots = array();
		}
		$seatingDef = new SeatingDef($event_players, $event_tables, $event_games, $restrictions, $team_size, $team_slots);
		$restrict_mapping = $seatingDef->normalizeRestrictions();

		// --- 4. Get or create canonical seating from seatings table ---
		Db::begin();
		$found = $seatingDef->findSeating();
		Db::commit();
		
		$seating = $found->seating;

		// findSeating()'s warning is deliberately not shown here. It says a new or adapted
		// seating was made and offers a link to optimize it, which is what the offer below asks
		// about anyway - two dialogs in a row saying the same thing. Its wording lives in the
		// offer now. api/ops/seating.php still shows it, having no offer of its own.
		//
		// Tell the caller whether this seating is one the optimizer has never worked on. "new"
		// was generated from scratch just now and "similar" was adapted from a seating for a
		// different set of rules; either way it is at version 0.0 and there is a lot to gain
		// from optimizing it. "found" is a stored seating the background optimizer has already
		// been improving for hours, and offering to redo that would be a waste of the user's
		// ten minutes. The hash goes along because the optimizer works on the canonical seating,
		// which is named by the hash rather than by the event.
		$this->response['seating_status'] = $found->status;
		$this->response['seating_hash'] = $seatingDef->hash;

		// The seating is applied either way, but the organizer must be told when a "separate
		// these players" rule could not be honoured, otherwise they run the tournament assuming
		// it was. With one table it can be impossible in principle: two players who each play
		// $games of the rounds are forced to share at least (2 * games - rounds) of them, and the
		// seating above is already arranged so they share no more than that minimum.
		$pairs_kept = $seatingDef->satisfiesRestrictions($seating);
		if (!$pairs_kept)
		{
			$forced_meetings = $seatingDef->forcedMeetings();
			if ($forced_meetings > 0)
			{
				$this->setUserMessage(get_label(
					'Some players you asked to separate cannot be separated: with one table they are forced to share at least [0] games. They have been seated so that they share as few games as possible.',
					$forced_meetings));
			}
			else
			{
				$this->setUserMessage(get_label(
					'Some players you asked to separate ended up at the same table. They have been seated so that they share as few games as possible.'));
			}
		}
		
		// --- 5. Build final mapping [seating_slot => user_id] ---
		$final_mapping = $this->build_slot_mapping($seating, $event_players, $restrict_mapping, $reg_users, $welcome_pairs, $avoid_pairs);

		// --- 6. Apply event-specific judge restrictions (not stored in seatings table) ---
		$table_restrictions = $this->build_judge_table_restrictions($tournament_id, $club_id, $event_tables, $final_mapping);
		if (!is_null($table_restrictions))
		{
			// The round gets a seating of its own here: the tables of every game put in the
			// order that keeps these players from those tables, and then the search that makes
			// the seatings run on it for a moment with those places closed to it - see
			// seating_keep_from_tables(). The tables used to be exchanged and nothing more, which
			// kept the rule and threw away the balance of the tables for everybody else.
			$kept = seating_keep_from_tables($seatingDef, $seating, $table_restrictions);
			$seating = $kept->seating;
			// Either kind of rule can turn out impossible to keep, and the organizer must be
			// told, as above. A player left at the table of a referee he was to be kept from
			// used to be left there in silence.
			if ($kept->violations > 0)
			{
				$this->setUserMessage(get_label('Some players you asked to separate from a referee still play some games at the table of that referee.'));
			}
			if ($pairs_kept && !$seatingDef->satisfiesRestrictions($seating))
			{
				$this->setUserMessage(get_label(
					'Some players you asked to separate ended up at the same table. They have been seated so that they share as few games as possible.'));
			}
		}
			
		$misc = is_null($misc_str) ? new stdClass() : json_decode($misc_str);
		if (is_null($misc)) { $misc = new stdClass(); }
		$this->assign_seating_to_event($event_id, $misc, $seatingDef->hash, $seating, $final_mapping);
		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
	}

	function set_seating_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Generate seating for a tournament round.');
		$help->request_param('event_id', 'The event (round) to generate seating for.');
		return $help;
	}

}

$page = new ApiPage();
$page->run('Event Operations', CURRENT_VERSION);

?>
