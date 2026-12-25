<?php

require_once '../../include/api.php';
require_once '../../include/stream.php';
require_once '../../include/tournament.php';
require_once '../../include/series.php';
require_once '../../include/notification.php';
require_once '../../include/message.php';
require_once '../../include/datetime.php';
require_once '../../include/scoring.php';
require_once '../../include/image.php';
require_once '../../include/game.php';
require_once '../../include/mwt.php';
require_once '../../include/seating.php';
require_once '../../include/tournament_schema.php';
require_once '../../include/names.php';
require_once '../../include/user.php';
require_once '../../include/city.php';
require_once '../../include/country.php';

define('CURRENT_VERSION', 0);

// $tournament_names is the Names of the tournament: the names it is being saved with. The tournament may
// have the old ones in the database still, but its new name is there by get_id(), and is read by that.
// Every recipient gets the tournament and the club named in their own language - or in another one,
// when the name has none in it or their language is none (notification_name_of()), never empty.
// $stars - as they are kept: series_membership_stars() of what was asked. Not what came in the request;
// that goes into the text of the notification, which is HTML.
function send_series_notification($filename, $tournament_id, $tournament_names, $club_id, $series_id, $stars)
{
	global $_profile;

	$stars = (int)$stars;
	
	// Tells the managers of the league owning the series about the tournament participating in it.
	// A league manager needs to know: the stars are assigned by the organizers of the tournament,
	// not by them. Whoever did it is not told, even if they manage the league too.
	//
	// A series of a club notifies nobody. Its managers are all equal and none of them is being
	// told about a decision somebody else made - they look when they want to know. The query
	// returns no rows for such a series, because its league_id is null.
	$query = new DbQuery(
		'SELECT u.id, u.def_lang, s.name_id, l.name_id, c.name_id'.
		' FROM series s' .
		' JOIN leagues l ON l.id = s.league_id' .
		// The managers of the league, not its referees: they cannot correct the stars.
		' JOIN league_managers lm ON lm.league_id = s.league_id AND (lm.flags & ' . USER_PERM_MANAGER . ') <> 0' .
		' JOIN users u ON u.id = lm.user_id' .
		' JOIN clubs c ON c.id = ?'.
		' WHERE s.id = ? AND u.id <> ?', $club_id, $series_id, $_profile->user_id);
	while ($row = $query->next())
	{
		list($user_id, $user_lang, $series_name_id, $league_name_id, $club_name_id) = $row;
		// In the language of the manager - or in another one, when a name has none in it.
		$series_name = notification_name_of($series_name_id, $user_lang);
		$league_name = notification_name_of($league_name_id, $user_lang);
		$club_name = notification_name_of($club_name_id, $user_lang);
		$tournament_name = notification_name_of($tournament_names->get_id(), $user_lang);
		$text = in_lang($user_lang, function() use ($filename, $tournament_name, $series_name, $league_name, $club_name, $stars)
		{
			global $_profile;
			$sender = notification_name($_profile->user_name);
			$tournament = notification_name($tournament_name);
			$series_str = notification_name($series_name) . ' (' . notification_name($league_name) . ')';
			$club = notification_name($club_name);
			if ($filename == 'tournament_series_remove')
			{
				return get_label('[0] from [1] removed the tournament [2] from [3].', $sender, $club, $tournament, $series_str);
			}
			// A series that gives no stars (series_membership_stars() is 0) is not "with 0 stars".
			if ($stars <= 0)
			{
				return get_label('[0] from [1] requested to hold the tournament [2] in [3]. Check and correct it if it is not right.',
					$sender, $club, $tournament, $series_str);
			}
			return get_label('[0] from [1] requested to hold the tournament [2] in [3] with [4] stars. Check and correct it if it is not right.',
				$sender, $club, $tournament, $series_str, $stars . ' ' . tournament_stars_str($stars, false));
		});
		notify($user_id, NOTIFICATION_TOURNAMENT_SERIES, $tournament_id, $text, 'tournament_info.php?id=' . $tournament_id);
	}
}

function parse_id_from_url($url, $site_name)
{
	if (empty($url))
	{
		return null;
	}
	if (!is_null($url) && !is_numeric($url))
	{
		$url = parse_number_from_url($url, '/tournaments/');
		if ($url <= 0)
		{
			throw new Exc(get_label('Invalid [0] ID. Id has to be an integer, or a URL of the tournament in the [0] site.', $site_name));
		}
	}
	return $url;
}

function sync_seating_mapping($tournament_id)
{
	$eq = new DbQuery(
		'SELECT id, players, misc FROM events WHERE tournament_id = ? AND round = 0 AND misc IS NOT NULL',
		$tournament_id);
	$all_accepted = null;
	while ($erow = $eq->next())
	{
		list($event_id, $event_players, $misc_str) = $erow;
		$event_players = (int)$event_players;
		$misc = json_decode($misc_str);
		if (!isset($misc->seating) || !isset($misc->seating->mapping))
		{
			continue;
		}
		if ($all_accepted === null)
		{
			// In the order of their places in the table of players - see tournament_reg_places().
			$places = tournament_reg_current_places($tournament_id, USER_PERM_PLAYER);
			asort($places);
			$all_accepted = array_keys($places);
		}
		$mapping = (array)$misc->seating->mapping;
		$n = min($event_players, count($all_accepted));
		$accepted_set = array();
		for ($i = 0; $i < $n; ++$i)
		{
			$accepted_set[$all_accepted[$i]] = true;
		}
		$in_mapping = array();
		foreach ($mapping as $slot => $uid)
		{
			$uid = (int)$uid;
			if ($uid > 0)
			{
				if (isset($accepted_set[$uid]))
				{
					$in_mapping[$uid] = true;
				}
				else
				{
					$mapping[$slot] = 0;
				}
			}
		}
		for ($i = 0; $i < $n; ++$i)
		{
			$uid = $all_accepted[$i];
			if (isset($in_mapping[$uid]))
			{
				continue;
			}
			foreach ($mapping as $slot => $val)
			{
				if ((int)$val === 0)
				{
					$mapping[$slot] = $uid;
					$in_mapping[$uid] = true;
					break;
				}
			}
		}
		$misc->seating->mapping = array_values($mapping);
		Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
	}
}

class ApiPage extends OpsApiPageBase
{
	// The names of the tournament from the request - name, and name_xx for the languages that have their own. Tournament
	// names are not unique and may hold any characters, "Cup #2" among them, so they are not checked for either.
	private function get_names()
	{
		$names = new Names(0, get_label('tournament name'), NULL, 0, NULL, 'name', false);
		if (count($names->names) == 0 || $names->names[0]->name == '')
		{
			throw new Exc(get_label('Please enter [0].', get_label('tournament name')));
		}
		return $names;
	}

	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile, $_lang;
		$club_id = (int)get_required_param('club_id');
		check_permissions(PERMISSION_CLUB_MANAGER, $club_id);
		$club = $_profile->clubs[$club_id];
		
		if (is_sanctioned($club->city_id))
		{
			throw new Exc(get_label('Due to international sanctions against Russia, the creation of [0] in this country is currently unavailable.', get_label('tournaments')));
		}
		
		$names = $this->get_names();
		
		$fee = (int)get_optional_param('fee', -1);
		if ($fee < 0)
		{
			$fee = null;
		}
		$currency_id = (int)get_optional_param('currency_id', $club->currency_id);
		if (!is_null($currency_id) && $currency_id <= 0)
		{
			$currency_id = null;
		}
		$players = (int)get_optional_param('players', 0);
		if ($players < 10)
		{
			$players = 0;
		}
		$scoring_id = (int)get_optional_param('scoring_id', -1);
		$scoring_version = (int)get_optional_param('scoring_version', -1);
		$normalizer_id = (int)get_optional_param('normalizer_id', -1);
		$normalizer_version = (int)get_optional_param('normalizer_version', -1);
		$scoring_options = json_decode(get_optional_param('scoring_options', null));
		$scoring_options_str = json_encode($scoring_options);
		$parent_series = json_decode(get_optional_param('parent_series', '[]'));
		
		if ($scoring_id <= 0)
		{
			list($scoring_id) = Db::record(get_label('club'), 'SELECT scoring_id FROM clubs WHERE id = ?', $club_id);
		}
		
		// A tournament is not normalized unless a normalizer is asked for.
		if ($normalizer_id <= 0)
		{
			$normalizer_id = null;
		}
		
		if ($scoring_version < 0)
		{
			list($scoring_version) = Db::record(get_label('scoring'), 'SELECT MAX(version) FROM scoring_versions WHERE scoring_id = ?', $scoring_id);
		}
		if (!is_null($normalizer_id) && $normalizer_version < 0)
		{
			list($normalizer_version) = Db::record(get_label('scoring normalizer'), 'SELECT MAX(version) FROM normalizer_versions WHERE normalizer_id = ?', $normalizer_id);
		}
		
		$notes = get_optional_param('notes', '');
		$flags = (int)get_optional_param('flags', 0) & TOURNAMENT_EDITABLE_MASK;
		if (!is_permitted(PERMISSION_ADMIN))
		{
			$flags &= ~TOURNAMENT_ADMIN_EDITABLE_MASK;
		}
		// How the tournament is entered is the first thing its preparation asks, and nothing of it
		// can be set up before the answer - see TOURNAMENT_SOURCE_UNKNOWN.
		$flags = ($flags & ~TOURNAMENT_SOURCE_MASK) | TOURNAMENT_SOURCE_UNKNOWN;
		
		$langs = get_optional_param('langs', $club->langs);
		$rules_code = get_optional_param('rules_code', null);
		
		Db::begin();
		
		// Check if elite flag should be set. The stars that count are the ones that will be
		// stored - a series that does not grade its tournaments stores none, so a tournament
		// never becomes elite through such a series.
		foreach ($parent_series as $s)
		{
			list($sflags, $smax_stars) = Db::record(get_label('series~singular'), 'SELECT flags, max_stars FROM series WHERE id = ?', $s->id);
			if (series_membership_stars($smax_stars, $s->stars) > 1 && ($sflags & SERIES_FLAG_ELITE))
			{
				$flags |= TOURNAMENT_FLAG_ELITE;
				break;
			}
		}
		
		$address_id = (int)get_required_param('address_id');
		if ($address_id <= 0)
		{
			$address = htmlspecialchars(get_required_param('address'), ENT_QUOTES);
			check_address_name($address, $club_id);
			
			$city_id = (int)get_optional_param('city_id', 0);
			if ($city_id <= 0)
			{
				$city = get_required_param('city');
				$country_id = (int)get_optional_param('country_id', 0);
				if ($country_id <= 0)
				{
					$country_id = retrieve_country_id(get_required_param('country'));
				}
				$city_id = retrieve_city_id($city, $country_id, $club->timezone);
			}
			
			Db::exec(
				get_label('address'), 
				'INSERT INTO addresses (name_id, club_id, address, map_url, city_id, flags) values (?, ?, ?, \'\', ?, 0)',
				Names::get_single_id($address, get_label('Address name')), $club_id, $address, $city_id);
			list ($address_id) = Db::record(get_label('address'), 'SELECT LAST_INSERT_ID()');
			
			$log_details = new stdClass();
			$log_details->name = $address;
			$log_details->address = $address;
			$log_details->city_id = $city_id;
			db_log(LOG_OBJECT_ADDRESS, 'created', $log_details, $address_id, $club_id);
	
			$warning = load_map_info($address_id, '../../' . ADDRESS_PICS_DIR);
			if ($warning != null)
			{
				echo '<p>' . $warning . '</p>';
			}
		}
		
		if (get_optional_param('default_address', 0))
		{
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
			set_club_default_address($club_id, $address_id);
		}

		list($timezone) = Db::record(get_label('address'), 'SELECT c.timezone FROM addresses a JOIN cities c ON c.id = a.city_id WHERE a.id = ?', $address_id);
		$start_datetime = get_datetime(get_required_param('start'), $timezone);
		$end_datetime = get_datetime(get_required_param('end'), $timezone);
		$start = $start_datetime->getTimestamp();
		$end = $end_datetime->getTimestamp();
		if ($end <= $start)
		{
			throw new Exc(get_label('Tournament ends before or right after the start.'));
		}
		
		if ($rules_code == null)
		{
			$rules_code = $club->rules_code;
		}
		$rules_code = check_rules_code($rules_code);

		Db::exec(
			get_label('tournament'), 
			'INSERT INTO tournaments (name_id, club_id, address_id, start_time, duration, langs, notes, fee, currency_id, num_players, scoring_id, scoring_version, normalizer_id, normalizer_version, scoring_options, rules, flags) values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
			$names->get_id(), $club_id, $address_id, $start, $end - $start, $langs, $notes, $fee, $currency_id, $players, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, $scoring_options_str, $rules_code, $flags);
		list ($tournament_id) = Db::record(get_label('tournament'), 'SELECT LAST_INSERT_ID()');
		
		$log_details = new stdClass();
		$log_details->name = $names->to_string();
		$log_details->name_id = $names->get_id();
		$log_details->club_id = $club_id; 
		$log_details->address_id = $address_id; 
		$log_details->start = $start;
		$log_details->duration = $end - $start;
		$log_details->langs = $langs;
		$log_details->notes = $notes;
		if (!is_null($fee) && !is_null($currency_id))
		{
			$log_details->fee = $fee;
			$log_details->currency_id = $currency_id;
		}
		if ($players > 0)
		{
			$log_details->players = $players;
		}
		$log_details->scoring_id = $scoring_id;
		$log_details->scoring_version = $scoring_version;
		$log_details->normalizer_id = $normalizer_id;
		$log_details->normalizer_version = $normalizer_version;
		$log_details->scoring_options = $scoring_options_str;
		$log_details->rules_code = $rules_code;
		$log_details->flags = $flags;
		$log_details->parent_series = json_encode($parent_series);
		db_log(LOG_OBJECT_TOURNAMENT, 'created', $log_details, $tournament_id, $club_id);

		// No rounds yet: they are made on the Scheme tab of the preparation page, by hand or by a
		// tournament schema of a league - see apply_schema below.

		// create parent series records
		foreach ($parent_series as $s)
		{
			list($sflags, $smax_stars, $sstages, $sleague_id, $sclub_id) = Db::record(
				get_label('series~singular'), 'SELECT flags, max_stars, stages, league_id, club_id FROM series WHERE id = ?', $s->id);
			if ((series_plays($sflags) & SERIES_FLAG_PLAYS_TOURNAMENTS) == 0)
			{
				throw new Exc(get_label('This series does not take [0].', get_series_plays_name(SERIES_FLAG_PLAYS_TOURNAMENTS)));
			}
			if (!can_enter_series($sflags, new SeriesOwner($sleague_id, $sclub_id), $s->id))
			{
				throw new Exc(get_label('Only the people who run this series may enter a tournament or a subseries into it.'));
			}
			Db::exec(
				get_label('series~singular'),
				'INSERT INTO series_tournaments (tournament_id, series_id, stars, stage) values (?, ?, ?, ?)',
				$tournament_id, $s->id, series_membership_stars($smax_stars, $s->stars),
				series_requested_stage(new SeriesOwner($sleague_id, $sclub_id), $s->id, $sstages, $s, SERIES_STAGE_BASE));
			send_series_notification('tournament_series_add', $tournament_id, $names, $club_id, $s->id, series_membership_stars($smax_stars, $s->stars));
		}
		
		Db::commit();
		$this->response['tournament_id'] = $tournament_id;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER, 'Create tournament.');
		Names::help($help, 'Tournament', false);
		$help->request_param('club_id', 'Club id.');
		$series_help = $help->request_param('parent_series', 'Json array of series that this tournament belongs to. For example "[{id:2,stars:3},{id:4,stars:1,stage:1}]".', 'tournament does not belong to any series - same as "[]".');
			$series_help->sub_param('id', 'Series id');
			$series_help->sub_param('stars', 'Number of stars for this series.');
			$series_help->sub_param('stage', 'Which stage of the series this tournament belongs to, numbered the way tournaments number the rounds of their own playoff: ' . SERIES_STAGE_BASE . ' - the base stage, which is a qualifier of a series of tournaments and an ordinary tournament of a season, ' . SERIES_STAGE_FINAL . ' - the final, ' . SERIES_STAGE_SEMIFINAL . ' - the semifinal, ' . SERIES_STAGE_QUARTERFINAL . ' - the quarterfinal, and so on up to the number of stages the series has. A stage the series does not have falls back to ' . SERIES_STAGE_BASE . '. Only a manager of the series may set this; anybody else is ignored and the stage stays as it was.', 'the stage the series already has for this tournament, or ' . SERIES_STAGE_BASE . ' for a new one.');

		$help->request_param('start', 'Tournament start date. The preferred format is either timestamp or "yyyy-mm-dd". It tries to interpret any other date format but there is no guarantee it succeeds.');
		$help->request_param('end', 'Tournament end date. Exclusive. The preferred format is either timestamp or "yyyy-mm-dd". It tries to interpret any other date format but there is no guarantee it succeeds.');
		$help->request_param('fee', 'Admission rate. When <0 - admission rate is unknown.', '0.');
		$help->request_param('currency_id', 'Currency id for the admission rate. When <=0 - admission rate is unknown.', '0.');
		$help->request_param('players', 'Expected number of players. Zero for unknown.', '0.');
		$help->request_param('rules_code', 'Rules for this tournament.', 'default club rules are used.');
		$help->request_param('scoring_id', 'Scoring id for this tournament.', 'default club scoring system is used.');
		$help->request_param('scoring_version', 'Scoring version for this tournament.', 'the latest version of the system identified by scoring_id is used.');
		$help->request_param('normalizer_id', 'Normalizer id for this tournament. 0 means no normalization.', 'the tournament is not normalized.');
		$help->request_param('normalizer_version', 'Normalizer version for this tournament.', 'the latest version of the system identified by normalizer_id is used.');
		api_scoring_options_help($help->request_param('scoring_options', 'Scoring options for this tournament.', 'null is used. All values are assumed to be default.'));
		$help->request_param('notes', 'Tournament notes. Just a text.', 'empty.');
		$help->request_param('langs', 'Languages on this tournament. A bit combination language ids.' . valid_langs_help(), 'all club languages are used.');
		$help->request_param('flags', 'Tournament flags. A bit cobination of:<ol>' .
									'<li value="16">This is a long term tournament when set. Long term tournament is something like a season championship. Short-term tournament is a one day to one week competition.</li>' .
									'<li value="32">When a moderator starts a new game, they can assign it to the tournament even if the game is in a non-tournament or in any other tournament event.</li>' .
									'<li value="64">Tournament is pinned to the front page of the site (only site admins can do it)</li>' .
									'<li value="256">Teams tournament.</li>' .
									'<li value="512">No games information about this tournament - scores are entered manually.</li>' .
									'<li value="1024">This tournament has MVP as an award.</li>' .
									'<li value="2096">This tournament has best red as an award.</li>' .
									'<li value="4096">This tournament has best sheriff as an award.</li>' .
									'<li value="8192">This tournament has best black as an award.</li>' .
									'<li value="16384">This tournament has best don as an award.</li>' .
									'<li value="16777216">Games of the tournament are video streamed.</li>' .
									'</ol>', '0 is used.');
		$help->request_param('address_id', 'Address id of the tournament.', '<q>address</q>, <q>city</q>, and <q>country</q> are used to create new address.');
		$help->request_param('address', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the address line to create.', '<q>address_id</q> must be set');
		$help->request_param('country', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the country name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a country with this name, new country is created.', '<q>address_id</q> must be set');
		$help->request_param('city', 'When address_id is not set, <?php echo PRODUCT_NAME; ?> creates new address. This is the city name for the new address. If <?php echo PRODUCT_NAME; ?> can not find a city with this name, new city is created.', '<q>address_id</q> must be set');
		$help->request_param('default_address', '1 to make the address of the tournament - the one given in <q>address_id</q>, or the new one - the default address of the club, which the forms of new events and tournaments offer first. Only for the managers and the referees of the club.', 'the default address of the club remains the same.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------
	function change_op()
	{
		global $_profile, $_lang;
		$tournament_id = (int)get_required_param('tournament_id');
		
		Db::begin();
		
		list ($club_id, $old_name_id, $old_start, $old_duration, $old_timezone, $old_address_id, $old_scoring_id, $old_scoring_version, $old_normalizer_id, $old_normalizer_version, $old_scoring_options, $old_fee, $old_currency_id, $old_num_players, $old_langs, $old_notes, $old_flags, $old_rules_code, $old_mwt_id, $old_imafia_id, $old_emo_id, $old_preparation_stage, $old_team_size) =
			Db::record(get_label('tournament'), 'SELECT t.club_id, t.name_id, t.start_time, t.duration, ct.timezone, t.address_id, t.scoring_id, t.scoring_version, t.normalizer_id, t.normalizer_version, t.scoring_options, t.fee, t.currency_id, t.num_players, t.langs, t.notes, t.flags, t.rules, t.mwt_id, t.imafia_id, t.emo_id, t.preparation_stage, t.team_size FROM tournaments t' .
			' JOIN addresses a ON a.id = t.address_id' .
			' JOIN cities ct ON ct.id = a.city_id' .
			' WHERE t.id = ?', $tournament_id);
		
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if (isset($_profile->clubs[$club_id]))
		{
			$club = $_profile->clubs[$club_id];
		}
		else
		{
			$club = new stdClass();
			list($club->name) = Db::record(get_label('club'), 'SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
		}
		
		// Without a name in the request the tournament keeps the names it has.
		if (isset($_REQUEST['name']))
		{
			$names = $this->get_names();
			$name_id = $names->get_id();
		}
		else
		{
			$name_id = $old_name_id;
			$names = new Names($name_id, get_label('tournament name'));
		}
		$fee = (int)get_optional_param('fee', $old_fee);
		if (!is_null($fee) && $fee < 0)
		{
			$fee = null;
		}
		$currency_id = (int)get_optional_param('currency_id', $old_currency_id);
		if (!is_null($currency_id) && $currency_id <= 0)
		{
			$currency_id = null;
		}
		$num_players = (int)get_optional_param('players', $old_num_players);
		if ($num_players < 10)
		{
			$num_players = 0;
		}
		$scoring_id = get_optional_param('scoring_id', $old_scoring_id);
		$scoring_version = get_optional_param('scoring_version', -1);
		$normalizer_id = get_optional_param('normalizer_id', $old_normalizer_id);
		$normalizer_version = get_optional_param('normalizer_version', -1);
		if ($normalizer_id <= 0)
		{
			$normalizer_id = null;
			$normalizer_version = null;
		}
		$scoring_options = get_optional_param('scoring_options', $old_scoring_options);
		$rules_code = check_rules_code(get_optional_param('rules_code', $old_rules_code));
		$preparation_stage = (int)get_optional_param('preparation_stage', $old_preparation_stage);
		$old_team_size = max(1, (int)$old_team_size);
		$team_size = max(1, (int)get_optional_param('team_size', $old_team_size));

		$update_flags = (int)get_optional_param('update_flags', 0);
		
		if ($scoring_version < 0)
		{
			if ($scoring_id == $old_scoring_id)
			{
				$scoring_version = $old_scoring_version;
			}
			else
			{
				list($scoring_version) = Db::record(get_label('scoring'), 'SELECT MAX(version) FROM scoring_versions WHERE scoring_id = ?', $scoring_id);
			}
		}
		
		if (!is_null($normalizer_id) && $normalizer_version < 0)
		{
			if ($normalizer_id == $old_normalizer_id)
			{
				$normalizer_version = $old_normalizer_version;
			}
			else
			{
				list($normalizer_version) = Db::record(get_label('scoring normalizer'), 'SELECT MAX(version) FROM normalizer_versions WHERE normalizer_id = ?', $normalizer_id);
			}
		}
		
		$notes = get_optional_param('notes', $old_notes);
		$langs = get_optional_param('langs', $old_langs);
		$flags = (int)get_optional_param('flags', $old_flags);
		// The settings of a tournament are no longer all on one form: the preparation page sets
		// some of the flags on its tabs, and the form the rest. Each says which ones it means,
		// and the others stay as they are.
		$flags_mask = (int)get_optional_param('flags_mask', TOURNAMENT_EDITABLE_MASK) & TOURNAMENT_EDITABLE_MASK;
		$flags = ($flags & $flags_mask) + ($old_flags & ~$flags_mask);
		if (!is_permitted(PERMISSION_ADMIN))
		{
			$flags = ($flags & ~TOURNAMENT_ADMIN_EDITABLE_MASK) + ($old_flags & TOURNAMENT_ADMIN_EDITABLE_MASK);
		}
		// What the table hides is set by set_hiding and hide_table, together with the tours the
		// hiding starts from, which the flags do not hold.
		$flags = ($flags & ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK)) | ($old_flags & (TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK));
		// How the tournament is entered has a parameter of its own - the form that edits a
		// tournament does not know of it, and would take it off every time it saved. See
		// TOURNAMENT_SOURCE_MASK.
		$source = (int)get_optional_param('source', -1);
		if ($source < TOURNAMENT_SOURCE_MR || $source > TOURNAMENT_SOURCE_EMO)
		{
			$source = $old_flags & TOURNAMENT_SOURCE_MASK;
		}
		$flags = ($flags & ~TOURNAMENT_SOURCE_MASK) | $source;
		// Single games of the ordinary days are assigned only to a long-term tournament.
		if (($flags & TOURNAMENT_FLAG_LONG_TERM) == 0)
		{
			$flags &= ~TOURNAMENT_FLAG_SINGLE_GAME;
		}

		$address_id = get_optional_param('address_id', $old_address_id);
		if ($address_id != $old_address_id)
		{
			list ($timezone) = Db::record(get_label('address'), 'SELECT c.timezone FROM addresses a JOIN cities c ON a.city_id = c.id WHERE a.id = ?', $address_id);
			update_tournament_stats($tournament_id);
		}
		else
		{
			$timezone = $old_timezone;
		}
		
		$old_start_datetime = get_datetime($old_start, $old_timezone);
		$old_end_datetime = get_datetime($old_start + $old_duration, $old_timezone);
		$start_datetime = get_datetime(get_optional_param('start', datetime_to_string($old_start_datetime)), $timezone);
		$end_datetime = get_datetime(get_optional_param('end', datetime_to_string($old_end_datetime)), $timezone);
		$start = $start_datetime->getTimestamp();
		$end = $end_datetime->getTimestamp();
		$duration = $end - $start;
		if ($duration <= 0)
		{
			throw new Exc(get_label('Tournament ends before or right after the start.'));
		}
		
		$mwt_id = parse_id_from_url(get_optional_param('mwt_id', $old_mwt_id), 'MWT');
		if ($mwt_id != $old_mwt_id)
		{
			$query = new DbQuery(
				'SELECT t.id, t.flags, nt.name'.
				' FROM tournaments t'.
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
				' WHERE t.id <> ? AND t.mwt_id = ?', $tournament_id, $mwt_id);
			if ($row = $query->next())
			{
				list($mwt_tournament_id, $mwt_tournament_flags, $mwt_tournament_name) = $row;
				throw new Exc(get_label('[3] ID [0] is already used by <a href="tournament.php?id=[1]">[2]</a>', $mwt_id, $mwt_tournament_id, $mwt_tournament_name, 'MWT'));
			}
		}
		
		$imafia_id = parse_id_from_url(get_optional_param('imafia_id', $old_imafia_id), 'iMafia');
		if ($imafia_id != $old_imafia_id)
		{
			$query = new DbQuery(
				'SELECT t.id, t.flags, nt.name'.
				' FROM tournaments t'.
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
				' WHERE t.id <> ? AND t.imafia_id = ?', $tournament_id, $imafia_id);
			if ($row = $query->next())
			{
				list($imafia_tournament_id, $imafia_tournament_flags, $imafia_tournament_name) = $row;
				throw new Exc(get_label('[3] ID [0] is already used by <a href="tournament.php?id=[1]">[2]</a>', $imafia_id, $imafia_tournament_id, $imafia_tournament_name, 'Emotion Games'));
			}
		}
		
		$emo_id = parse_id_from_url(get_optional_param('emo_id', $old_emo_id), 'Emotion.games');
		if ($emo_id != $old_emo_id)
		{
			$query = new DbQuery(
				'SELECT t.id, t.flags, nt.name'.
				' FROM tournaments t'.
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & '.$_lang.') <> 0'.
				' WHERE t.id <> ? AND t.emo_id = ?', $tournament_id, $emo_id);
			if ($row = $query->next())
			{
				list($emo_tournament_id, $emo_tournament_flags, $emo_tournament_name) = $row;
				throw new Exc(get_label('[3] ID [0] is already used by <a href="tournament.php?id=[1]">[2]</a>', $emo_id, $emo_tournament_id, $emo_tournament_name, 'Emotion.games'));
			}
		}
		
		// Delete caches
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		
		// update parent series records
		$parent_series = json_decode(get_optional_param('parent_series', null));
		$parent_series_changed = false;
		if (!is_null($parent_series))
		{
			$old_parent_series = array();
			$query = new DbQuery(
				'SELECT s.id, st.stars, st.stage, s.max_stars, s.stages, s.league_id, s.club_id, s.flags' .
				' FROM series_tournaments st JOIN series s ON s.id = st.series_id WHERE st.tournament_id = ?', $tournament_id);
			while ($row = $query->next())
			{
				$s = new stdClass();
				list($s->id, $s->stars, $s->stage, $s->max_stars, $s->stages, $s->league_id, $s->club_id, $s->series_flags) = $row;
				$s->stage = (int)$s->stage;
				$old_parent_series[$s->id] = $s;
			}
			
			$flags &= ~TOURNAMENT_FLAG_ELITE;
			foreach ($parent_series as $s)
			{
				$changed = false;
				if (isset($old_parent_series[$s->id]))
				{
					$os = $old_parent_series[$s->id];
					$stars = series_membership_stars($os->max_stars, $s->stars);
					if ($os->stars != $stars)
					{
						Db::exec(
							get_label('series~singular'), 
							'UPDATE series_tournaments SET stars = ? WHERE series_id = ? AND tournament_id = ?', $stars, $s->id, $tournament_id);
						if ($flags & TOURNAMENT_FLAG_FINISHED)
						{
							Db::exec(get_label('series~singular'), 'UPDATE series SET flags = flags | ' . SERIES_FLAG_DIRTY . ' WHERE id = ?', $s->id);
						}
						send_series_notification('tournament_series_change', $tournament_id, $names, $club_id, $s->id, $stars);
						$changed = true;
					}
					$stage = series_requested_stage(new SeriesOwner($os->league_id, $os->club_id), $s->id, $os->stages, $s, $os->stage);
					if ($os->stage != $stage)
					{
						Db::exec(
							get_label('series~singular'),
							'UPDATE series_tournaments SET stage = ? WHERE series_id = ? AND tournament_id = ?',
							$stage, $s->id, $tournament_id);
						$changed = true;
					}
					unset($old_parent_series[$s->id]);
				}
				else
				{
					list($sflags, $smax_stars, $sstages, $sleague_id, $sclub_id) = Db::record(
						get_label('series~singular'), 'SELECT flags, max_stars, stages, league_id, club_id FROM series WHERE id = ?', $s->id);
					if ((series_plays($sflags) & SERIES_FLAG_PLAYS_TOURNAMENTS) == 0)
					{
						throw new Exc(get_label('This series does not take [0].', get_series_plays_name(SERIES_FLAG_PLAYS_TOURNAMENTS)));
					}
					if (!can_enter_series($sflags, new SeriesOwner($sleague_id, $sclub_id), $s->id))
					{
						throw new Exc(get_label('Only the people who run this series may enter a tournament or a subseries into it.'));
					}
					Db::exec(
						get_label('series~singular'),
						'INSERT INTO series_tournaments (tournament_id, series_id, stars, stage) values (?, ?, ?, ?)',
						$tournament_id, $s->id, series_membership_stars($smax_stars, $s->stars),
						series_requested_stage(new SeriesOwner($sleague_id, $sclub_id), $s->id, $sstages, $s, SERIES_STAGE_BASE));
					send_series_notification('tournament_series_add', $tournament_id, $names, $club_id, $s->id, series_membership_stars($smax_stars, $s->stars));
					$changed = true;
				}
				
				if ($changed)
				{
					if ($flags & TOURNAMENT_FLAG_FINISHED)
					{
						Db::exec(get_label('series~singular'), 'UPDATE series SET flags = flags | ' . SERIES_FLAG_DIRTY . ' WHERE id = ?', $s->id);
					}
					$parent_series_changed = true;
				}
				
				list($sflags, $smax_stars) = Db::record(get_label('series~singular'), 'SELECT flags, max_stars FROM series WHERE id = ?', $s->id);
				if (series_membership_stars($smax_stars, $s->stars) > 1 && ($sflags & SERIES_FLAG_ELITE))
				{
					$flags |= TOURNAMENT_FLAG_ELITE;
				}
			}
			
			foreach ($old_parent_series as $parent_series_id => $s)
			{
				// A link to a private series stays where it is unless the one taking it off runs that
				// series. Whoever cannot add a tournament to it cannot take one out either.
				if (!can_enter_series($s->series_flags, new SeriesOwner($s->league_id, $s->club_id), $parent_series_id))
				{
					continue;
				}
				Db::exec(
					get_label('series~singular'), 
					'DELETE FROM series_tournaments WHERE tournament_id = ? AND series_id = ?', $tournament_id, $parent_series_id);
				send_series_notification('tournament_series_remove', $tournament_id, $names, $club_id, $parent_series_id, $s->stars);
			}
		}
			
		// reset TOURNAMENT_FLAG_FINISHED flag if needed
		if (
			(($old_flags & TOURNAMENT_FLAG_MANUAL_SCORE) != 0 && (($flags & TOURNAMENT_FLAG_MANUAL_SCORE) == 0)) ||
			($old_flags & TOURNAMENT_FLAG_FORCE_NUM_PLAYERS) != ($flags & TOURNAMENT_FLAG_FORCE_NUM_PLAYERS) ||
			$old_num_players != $num_players ||
			$old_scoring_id != $scoring_id ||
			$old_scoring_options != $scoring_options ||
			$old_scoring_version != $scoring_version ||
			$old_normalizer_id != $normalizer_id ||
			$old_normalizer_version != $normalizer_version)
		{
			$flags &= ~TOURNAMENT_FLAG_FINISHED;
		}
		
		if (
			$rules_code != $old_rules_code ||
			$scoring_id != $old_scoring_id || 
			$scoring_version != $old_scoring_version)
		{
			Db::exec(get_label('round'), 'UPDATE events SET rules = ?, scoring_id = ?, scoring_version = ? WHERE tournament_id = ?', $rules_code, $scoring_id, $scoring_version, $tournament_id);
		}
		
		if ($scoring_options != $old_scoring_options)
		{
			$ops = json_decode($scoring_options);
			$old_ops = json_decode($old_scoring_options);
			if (isset($ops->flags) && (!isset($old_ops->flags) || $ops->flags != $old_ops->flags))
			{
				$query = new DbQuery('SELECT id, scoring_options FROM events WHERE tournament_id = ?', $tournament_id);
				while ($row = $query->next())
				{
					list ($round_id, $round_ops) = $row;
					$round_ops = json_decode($round_ops);
					$round_ops->flags = $ops->flags;
					Db::exec(get_label('round'), 'UPDATE events SET scoring_options = ? WHERE id = ?', json_encode($round_ops), $round_id);
				}
			}
		}
	
		if ($rules_code != $old_rules_code && ($update_flags & UPDATE_FLAG_CLUB) != 0)
		{
			Db::exec(get_label('club'), 'UPDATE clubs SET rules = ? WHERE id = ?', $rules_code, $club_id);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $club_id);
			Db::exec(get_label('events'), 'UPDATE events SET rules = ? WHERE club_id = ? AND start_time > UNIX_TIMESTAMP()', $rules_code, $club_id);
			if (isset($_profile->clubs[$club_id]))
			{
				$_profile->clubs[$club_id]->rules_code = $rules_code;
			}
		}
	
		// update tournament
		Db::exec(
			get_label('tournament'), 
			'UPDATE tournaments SET name_id = ?, address_id = ?, start_time = ?, duration = ?, langs = ?, notes = ?, fee = ?, currency_id = ?, num_players = ?, scoring_id = ?, scoring_version = ?, normalizer_id = ?, normalizer_version = ?, scoring_options = ?, flags = ?, mwt_id = ?, imafia_id = ?, emo_id = ?, rules = ?, preparation_stage = ?, team_size = ? WHERE id = ?',
			$name_id, $address_id, $start, $duration, $langs, $notes, $fee, $currency_id, $num_players, $scoring_id, $scoring_version, $normalizer_id, $normalizer_version, $scoring_options, $flags, $mwt_id, $imafia_id, $emo_id, $rules_code, $preparation_stage, $team_size, $tournament_id);
		// Remembered before anything else is written: every statement has affected rows of its
		// own, and the logging below is asking about this one.
		$tournament_changed = (Db::affected_rows() > 0);

		// A seating is built for one team size - see set_scheme_op().
		if ($team_size != $old_team_size)
		{
			$query = new DbQuery('SELECT id FROM events WHERE tournament_id = ?', $tournament_id);
			while ($row = $query->next())
			{
				clear_event_seating((int)$row[0]);
			}
		}

		// The rounds of a tournament are played inside it, so when its dates move the rounds move
		// with them. A round that began with the tournament begins with it still, and one that ran
		// to its end runs to the new end - which is what makes stretching a tournament stretch the
		// rounds nobody has given dates of their own. The rest keep theirs and are only kept
		// inside the tournament, the way finish_op keeps them inside a tournament cut short.
		//
		// A long-term tournament has no rounds: what hangs on it are the events of the club's
		// ordinary days, each played on its own day. Those are nobody's to move, so the dates of
		// a long-term tournament are its own and stop there.
		if (($flags & TOURNAMENT_FLAG_LONG_TERM) == 0 && ($start != $old_start || $duration != $old_duration))
		{
			$old_end = $old_start + $old_duration;
			$end = $start + $duration;
			$query = new DbQuery('SELECT id, start_time, duration FROM events WHERE tournament_id = ?', $tournament_id);
			while ($row = $query->next())
			{
				list ($round_id, $round_start, $round_duration) = $row;
				$round_start = (int)$round_start;
				$round_end = $round_start + (int)$round_duration;

				$round_start = ($round_start <= $old_start) ? $start : max($round_start, $start);
				$round_end = ($round_end >= $old_end) ? $end : min($round_end, $end);
				// A round squeezed out of the tournament altogether keeps what is left of it.
				$round_start = min($round_start, $end);
				$round_end = max($round_end, $round_start);

				Db::exec(get_label('round'), 'UPDATE events SET start_time = ?, duration = ? WHERE id = ?',
					$round_start, $round_end - $round_start, $round_id);
			}
		}

		// Whether the roles are shown is the tournament's default, so turning it over here turns
		// it over in every round and at every table. What a stream actually sends is read off
		// the table, so the tables are written as well and not left to consult this afterwards -
		// see STREAM_FLAG_HIDE_ROLES and stream_set_table_roles().
		if (($flags & TOURNAMENT_FLAG_HIDE_ROLES) != ($old_flags & TOURNAMENT_FLAG_HIDE_ROLES))
		{
			$hide_roles = (($flags & TOURNAMENT_FLAG_HIDE_ROLES) != 0);
			Db::exec(get_label('round'), 'UPDATE events SET flags = flags ' .
				($hide_roles ? ('| ' . EVENT_FLAG_HIDE_ROLES) : ('& ~' . EVENT_FLAG_HIDE_ROLES)) .
				' WHERE tournament_id = ?', $tournament_id);
			stream_set_table_roles(stream_tournament($tournament_id), $hide_roles);
		}

		if ($tournament_changed || $parent_series_changed)
		{
			$log_details = new stdClass();
			if ($name_id != $old_name_id)
			{
				$log_details->name = $names->to_string();
				$log_details->name_id = $name_id;
			}
			if ($address_id != $old_address_id)
			{
				$log_details->address_id = $address_id;
			}
			if ($start != $old_start)
			{
				$log_details->start = $start;
			}
			if ($duration != $old_duration)
			{
				$log_details->duration = $duration;
			}
			if ($langs != $old_langs)
			{
				$log_details->langs = $langs;
			}
			if ($notes != $old_notes)
			{
				$log_details->notes = $notes;
			}
			if ($fee != $old_fee)
			{
				$log_details->fee = $fee;
			}
			if ($currency_id != $old_currency_id)
			{
				$log_details->currency_id = $currency_id;
			}
			if ($num_players != $old_num_players)
			{
				$log_details->num_players = $num_players;
			}
			if ($scoring_id != $old_scoring_id || $scoring_version != $old_scoring_version)
			{
				$log_details->scoring_id = $scoring_id;
				$log_details->scoring_version = $scoring_version;
			}
			if ($normalizer_id != $old_normalizer_id || $normalizer_version != $old_normalizer_version)
			{
				$log_details->normalizer_id = $normalizer_id;
				$log_details->normalizer_version = $normalizer_version;
			}
			if ($scoring_options != $old_scoring_options)
			{
				$log_details->scoring_options = $scoring_options;
			}
			if ($flags != $old_flags)
			{
				$log_details->flags = $flags;
			}
			if ($old_mwt_id != $mwt_id)
			{
				$log_details->mwt_id = $mwt_id;
			}
			if ($old_imafia_id != $imafia_id)
			{
				$log_details->imafia_id = $imafia_id;
			}
			if ($old_emo_id != $emo_id)
			{
				$log_details->emo_id = $emo_id;
			}
			if ($team_size != $old_team_size)
			{
				$log_details->team_size = $team_size;
			}
			if ($parent_series_changed)
			{
				$log_details->parent_series = json_encode($parent_series);
			}

			if ($rules_code != $old_rules_code)
			{
				$log_details->rules_code = $rules_code;
			}
			db_log(LOG_OBJECT_TOURNAMENT, 'changed', $log_details, $tournament_id, $club_id);
		}
		
		Db::commit();
	}
	
	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Change tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		Names::help($help, 'Tournament', true);
		$series_help = $help->request_param('parent_series', 'Json array of series that this tournament belongs to. For example "[{id:2,stars:3},{id:4,stars:1,stage:1}]".', 'remains the same.');
			$series_help->sub_param('id', 'Series id');
			$series_help->sub_param('stars', 'Number of stars for this series.');
			$series_help->sub_param('stage', 'Which stage of the series this tournament belongs to, numbered the way tournaments number the rounds of their own playoff: ' . SERIES_STAGE_BASE . ' - the base stage, which is a qualifier of a series of tournaments and an ordinary tournament of a season, ' . SERIES_STAGE_FINAL . ' - the final, ' . SERIES_STAGE_SEMIFINAL . ' - the semifinal, ' . SERIES_STAGE_QUARTERFINAL . ' - the quarterfinal, and so on up to the number of stages the series has. A stage the series does not have falls back to ' . SERIES_STAGE_BASE . '. Only a manager of the series may set this; anybody else is ignored and the stage stays as it was.', 'the stage the series already has for this tournament, or ' . SERIES_STAGE_BASE . ' for a new one.');

		$help->request_param('start', 'Tournament start date. The preferred format is either timestamp or "yyyy-mm-dd". It tries to interpret any other date format but there is no guarantee it succeeds.', 'remains the same.');
		$help->request_param('end', 'Tournament end date. Exclusive. The preferred format is either timestamp or "yyyy-mm-dd". It tries to interpret any other date format but there is no guarantee it succeeds.', 'remains the same.');
		$help->request_param('fee', 'Admission rate. Send -1 if unknown. Zero means free.', 'remains the same.');
		$help->request_param('currency_id', 'Currency id for the admission rate. Send 0 if unknown.', 'remains the same.');
		$help->request_param('players', 'Expected number of players. Zero for unknown.', 'remains the same.');
		$help->request_param('rules_code', 'Rules for this tournament.', 'remains the same.');
		$help->request_param('scoring_id', 'Scoring id for this tournament.', 'remains the same.');
		$help->request_param('scoring_version', 'Scoring version for this tournament.', 'remain the same, or set to the latest for current scoring if scoring_id is changed.');
		$help->request_param('normalizer_id', 'Normalizer id for this tournament.', 'remains the same.');
		$help->request_param('normalizer_version', 'Normalizer version for this tournament.', 'remain the same, or set to the latest for current normalizer if normalizer_id is changed.');
		api_scoring_options_help($help->request_param('scoring_options', 'Scoring options for this tournament.', 'remain the same.'));
		$help->request_param('notes', 'Tournament notes. Just a text.', 'remains the same.');
		$help->request_param('langs', 'Languages on this tournament. A bit combination of language ids.' . valid_langs_help(), 'remains the same.');
		$help->request_param('flags', 'Tournament flags. A bit cobination of:<ol>' .
									'<li value="16">This is a long term tournament when set. Long term tournament is something like a season championship. Short-term tournament is a one day to one week competition.</li>' .
									'<li value="32">When a moderator starts a new game, they can assign it to the tournament even if the game is in a non-tournament or in any other tournament event.</li>' .
									'<li value="64">Tournament is pinned to the front page of the site (only site admins can do it)</li>' .
									'<li value="256">Teams tournament.</li>' .
									'<li value="512">No games information about this tournament - scores are entered manually.</li>' .
									'<li value="1024">This tournament has MVP as an award.</li>' .
									'<li value="2096">This tournament has best red as an award.</li>' .
									'<li value="4096">This tournament has best sheriff as an award.</li>' .
									'<li value="8192">This tournament has best black as an award.</li>' .
									'<li value="16384">This tournament has best don as an award.</li>' .
									'<li value="16777216">Games of the tournament are video streamed.</li>' .
									'</ol>', 'remain the same.');
		$help->request_param('flags_mask', 'Which of the flags the flags parameter sets. The others remain the same.', 'all of the flags that can be edited.');
		$help->request_param('source', 'How the tournament is entered, which decides what its preparation asks for: ' .
									TOURNAMENT_SOURCE_MR . ' - its games are written down on this site, ' .
									TOURNAMENT_SOURCE_MWT . ' - its games are written down here but its seating is imported from Mafia World Tour, ' .
									TOURNAMENT_SOURCE_MANUAL . ' - nothing is known about its games and only its final table is typed in, ' .
									TOURNAMENT_SOURCE_IMAFIA . ' - its games are imported from iMafia, ' .
									TOURNAMENT_SOURCE_EMO . ' - its games are imported from Emotion.games.', 'remains the same.');
		$help->request_param('address_id', 'Address id of the tournament.', 'remains the same.');
		$help->request_param('team_size', 'Number of players in a team. 1 is an individual tournament, more than that makes it a team one. Changing it removes the seatings of all the rounds: a seating is made for one team size.', 'remains the same.');
		$help->request_param('mwt_id', 'Id of this tournament on the MWT site. It can be either integer or MWT site URL for the tournament (for example: <a href="https://mafiaworldtour.com/tournaments/2898">https://mafiaworldtour.com/tournaments/2898</a>).', "remains the same");
		$help->request_param('imafia_id', 'Id of this tournament on the iMafia site. It can be either integer or iMafia site URL for the tournament (for example: <a href="https://mafiaworldtour.com/tournaments/2898">https://mafiaworldtour.com/tournaments/2898</a>).', "remains the same");
		$help->request_param('emo_id', 'Id of this tournament on the emotion.games site.', "remains the same");
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// set_hiding
	//-------------------------------------------------------------------------------------------------------
	// What the scoring table, and the bonus points in it, are hidden from until the tournament
	// ends - see include/table_hiding.php. The referees can do it as well as the managers: they
	// are the ones who can see the actual table, and the ones running the stream.
	private static function hiding_mode_param($name, $old_mode)
	{
		$mode = (int)get_optional_param($name, $old_mode);
		if ($mode < TOURNAMENT_HIDE_NONE || $mode > TOURNAMENT_HIDE_FROM_QUARTER_FINALS)
		{
			throw new Exc(get_label('Invalid [0]', $name));
		}
		return $mode;
	}

	// Saves the hiding, and forgets the tables added up with the old one.
	private static function save_hiding($tournament_id, $club_id, $old_flags, $old_table_tour, $old_bonus_tour, $table_mode, $table_tour, $bonus_mode, $bonus_tour)
	{
		// A tour only means something with a mode that hides from a round, and from the first
		// tour is from the start of the round.
		$table_tour = (is_null(hiding_mode_round($table_mode)) || $table_tour <= 1) ? 0 : (int)$table_tour;
		$bonus_tour = (is_null(hiding_mode_round($bonus_mode)) || $bonus_tour <= 1) ? 0 : (int)$bonus_tour;
		// From the start of the main round is everything.
		if ($table_mode == TOURNAMENT_HIDE_FROM_MAIN_ROUND && $table_tour == 0)
		{
			$table_mode = TOURNAMENT_HIDE_ALL;
		}
		if ($bonus_mode == TOURNAMENT_HIDE_FROM_MAIN_ROUND && $bonus_tour == 0)
		{
			$bonus_mode = TOURNAMENT_HIDE_ALL;
		}

		$flags = ($old_flags & ~(TOURNAMENT_HIDE_TABLE_MASK | TOURNAMENT_HIDE_BONUS_MASK)) |
			($table_mode << TOURNAMENT_HIDE_TABLE_MASK_OFFSET) | ($bonus_mode << TOURNAMENT_HIDE_BONUS_MASK_OFFSET);
		if ($flags == $old_flags && $table_tour == $old_table_tour && $bonus_tour == $old_bonus_tour)
		{
			return;
		}

		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = ?, hide_table_tour = ?, hide_bonus_tour = ? WHERE id = ?', $flags, $table_tour, $bonus_tour, $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);

		$log_details = new stdClass();
		$log_details->hide_table = $table_mode;
		$log_details->hide_table_tour = $table_tour;
		$log_details->hide_bonus = $bonus_mode;
		$log_details->hide_bonus_tour = $bonus_tour;
		db_log(LOG_OBJECT_TOURNAMENT, 'changed', $log_details, $tournament_id, $club_id);
	}

	function set_hiding_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');

		Db::begin();
		list ($club_id, $old_flags, $old_table_tour, $old_bonus_tour) = Db::record(get_label('tournament'), 'SELECT club_id, flags, hide_table_tour, hide_bonus_tour FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);
		$old_flags = (int)$old_flags;
		$old_table_tour = (int)$old_table_tour;
		$old_bonus_tour = (int)$old_bonus_tour;

		$table_mode = ApiPage::hiding_mode_param('table', table_hiding_mode($old_flags));
		$table_tour = (int)get_optional_param('table_tour', $old_table_tour);
		$bonus_mode = ApiPage::hiding_mode_param('bonus', bonus_hiding_mode($old_flags));
		$bonus_tour = (int)get_optional_param('bonus_tour', $old_bonus_tour);
		ApiPage::save_hiding($tournament_id, $club_id, $old_flags, $old_table_tour, $old_bonus_tour, $table_mode, $table_tour, $bonus_mode, $bonus_tour);
		Db::commit();
	}

	function set_hiding_op_help()
	{
		$modes = '<ol>' .
			'<li value="' . TOURNAMENT_HIDE_NONE . '">Shown.</li>' .
			'<li value="' . TOURNAMENT_HIDE_ALL . '">Hidden altogether.</li>' .
			'<li value="' . TOURNAMENT_HIDE_FROM_MAIN_ROUND . '">Hidden starting from a tour of the main round.</li>' .
			'<li value="' . TOURNAMENT_HIDE_FROM_QUARTER_FINALS . '">Hidden starting from the quarter-final.</li>' .
			'<li value="' . TOURNAMENT_HIDE_FROM_SEMI_FINALS . '">Hidden starting from the semi-final.</li>' .
			'<li value="' . TOURNAMENT_HIDE_FROM_FINALS . '">Hidden in the final.</li>' .
			'</ol>';
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Set what the scoring table and the bonus points are hidden from until the tournament ends. The games played before that stay in the table.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('table', 'Where the scoring table is hidden from:' . $modes, 'remains the same.');
		$help->request_param('table_tour', 'For a table hidden starting from a round: the tour of the round it is hidden from. 0 - from the start of the round. For the main round it has to be 2 or more; from its start is hidden altogether.', 'remains the same.');
		$help->request_param('bonus', 'Where the bonus points are hidden from:' . $modes, 'remains the same.');
		$help->request_param('bonus_tour', 'The same as table_tour for the bonus points.', 'remains the same.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// hide_table
	//-------------------------------------------------------------------------------------------------------
	// Hiding the table right now, the way the streams page does it: from the tour after the last
	// one anything has been played in, or altogether when nothing has been played yet. Showing it
	// again shows it altogether. The bonus points are left as they are.
	function hide_table_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$hide = (int)get_required_param('hide') != 0;

		Db::begin();
		list ($club_id, $old_flags, $old_table_tour, $old_bonus_tour) = Db::record(get_label('tournament'), 'SELECT club_id, flags, hide_table_tour, hide_bonus_tour FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);
		$old_flags = (int)$old_flags;
		$old_table_tour = (int)$old_table_tour;
		$old_bonus_tour = (int)$old_bonus_tour;

		$table_mode = TOURNAMENT_HIDE_NONE;
		$table_tour = 0;
		if ($hide)
		{
			$table_mode = TOURNAMENT_HIDE_ALL;
			$last = hiding_last_played($tournament_id);
			if (!is_null($last))
			{
				$mode = hiding_round_mode($last->round);
				if (is_null($mode))
				{
					// A round deeper than the quarter-final has no mode of its own. The nearest
					// one hides the quarter-final on, and the rest of this round stays shown.
					$table_mode = TOURNAMENT_HIDE_FROM_QUARTER_FINALS;
				}
				else
				{
					$table_mode = $mode;
					$table_tour = $last->tour + 1;
				}
			}
		}
		ApiPage::save_hiding($tournament_id, $club_id, $old_flags, $old_table_tour, $old_bonus_tour, $table_mode, $table_tour, bonus_hiding_mode($old_flags), $old_bonus_tour);
		Db::commit();

		$this->response['hidden'] = is_table_hidden_now($tournament_id, Db::record(get_label('tournament'), 'SELECT flags FROM tournaments WHERE id = ?', $tournament_id)[0]);
	}

	function hide_table_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Hide the scoring table from now on until the tournament ends, or show it again. Hiding hides it from the tour after the last one a game has been played in, or altogether when nothing has been played; the games already played stay in the table. Showing shows it altogether.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('hide', '1 - hide the table, 0 - show it.');
		$help->response_param('hidden', 'Whether the table is hidden by now.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// cancel
	//-------------------------------------------------------------------------------------------------------
	function cancel_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		
		Db::begin();
		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = ((flags | ' . TOURNAMENT_FLAG_CANCELED . ') & ~' . TOURNAMENT_FLAG_FINISHED .') WHERE id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_TOURNAMENT, 'canceled', null, $tournament_id, $club_id);
		}
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::commit();
	}
	
	function cancel_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Cancel tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// restore
	//-------------------------------------------------------------------------------------------------------
	function restore_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		
		Db::begin();
		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id);
		
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = (flags & ~' . (TOURNAMENT_FLAG_CANCELED | TOURNAMENT_FLAG_FINISHED) . ') WHERE id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_TOURNAMENT, 'restored', null, $tournament_id, $club_id);
		}
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::commit();
	}
	
	function restore_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Restore canceled tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete
	//-------------------------------------------------------------------------------------------------------
	function delete_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$log_details = new stdClass();
		$prev_game_id = null;
		
		Db::begin();
		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		list($games_count) = Db::record(get_label('game'), 'SELECT count(*) FROM games WHERE tournament_id = ?', $tournament_id);
		if ($games_count > 0)
		{
			if (!is_permitted(PERMISSION_ADMIN))
			{
				throw new Exc(get_label('[0] games were played in this tournament. The operation is dangerous. Only site administrator can delete it. Please contact them at admin@mafiaratings.com.', $games_count));
			}
			
			$query = new DbQuery('SELECT id, end_time FROM games WHERE tournament_id = ? AND (flags & '.GAME_FLAG_RATING.') <> 0 ORDER BY end_time, id LIMIT 1', $tournament_id);
			if ($row = $query->next())
			{
				list($game_id, $end_time) = $row;
				$prev_game_id = null;
				$query = new DbQuery('SELECT id FROM games WHERE end_time < ? OR (end_time = ? AND id < ?) ORDER BY end_time DESC, id DESC', $end_time, $end_time, $game_id);
				if ($row = $query->next())
				{
					list($prev_game_id) = $row;
				}
				Game::rebuild_ratings($prev_game_id, $end_time);
				$log_details->rebuild_ratings = $prev_game_id;
			}
		}
		
		Db::exec(get_label('user'), 'DELETE FROM tournament_regs WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->users = Db::affected_rows();
		}
		Db::exec(get_label('user'), 'DELETE FROM tournament_invitations WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->invitations = Db::affected_rows();
		}
		Db::exec(get_label('team'), 'DELETE FROM tournament_teams WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->team = Db::affected_rows();
		}
		Db::exec(get_label('comment'), 'DELETE FROM tournament_comments WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->comments = Db::affected_rows();
		}
		Db::exec(get_label('user'), 'DELETE FROM tournament_places WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->places = Db::affected_rows();
		}
		Db::exec(get_label('album'), 'DELETE FROM photo_albums WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->photo_albums = Db::affected_rows();
		}
		Db::exec(get_label('video'), 'DELETE FROM videos WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->videos = Db::affected_rows();
		}
		Db::exec(get_label('game'), 'DELETE FROM current_games WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->current_games = Db::affected_rows();
		}
		
		// delete games
		Db::exec(get_label('game'), 'UPDATE rebuild_ratings SET game_id = ? WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $prev_game_id, $tournament_id); // it also triggers rebuilding mr_bonus_stats
		Db::exec(get_label('player'), 'DELETE FROM dons WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('player'), 'DELETE FROM mafiosos WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('player'), 'DELETE FROM sheriffs WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		// The players of these games may stop being rating players without them - see refresh_rating_players().
		$rating_user_ids = query_user_ids(new DbQuery('SELECT DISTINCT user_id FROM players WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id));
		Db::exec(get_label('player'), 'DELETE FROM players WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM objections WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM game_issues WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM mr_bonus_stats WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('comment'), 'DELETE FROM game_comments WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM mwt_games WHERE game_id IN (SELECT id FROM games WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM games WHERE tournament_id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->games = Db::affected_rows();
		}
		refresh_rating_players($rating_user_ids);
		
		// delete rounds
		$events_with_games = '';
		$sep = '';
		$query = new DbQuery('SELECT DISTINCT e.id FROM games g JOIN events e ON e.id = g.event_id WHERE e.tournament_id = ?', $tournament_id);
		while ($row = $query->next())
		{
			list($eid) = $row;
			$events_with_games .= $sep . $eid;
			$sep = ', ';
		}
		if (empty($events_with_games))
		{
			$del_condition1 = '';
			$del_condition2 = '';
		}
		else
		{
			$del_condition1 = ' AND event_id NOT IN('.$events_with_games.')';
			$del_condition2 = ' AND id NOT IN('.$events_with_games.')';
			Db::exec(get_label('round'), 'UPDATE events SET tournament_id = NULL, flags = flags & ~'.EVENT_MASK_HIDDEN.' WHERE id IN ('.$events_with_games.')');
			if (Db::affected_rows() > 0)
			{
				$log_details->rounds_updated = Db::affected_rows();
			}
		}
		
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM  tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
			
		Db::exec(get_label('user'), 'DELETE FROM event_regs WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('user'), 'DELETE FROM event_incomers WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('comment'), 'DELETE FROM event_comments WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('points'), 'DELETE FROM event_extra_points WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('mailing'), 'DELETE FROM event_mailings WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('place'), 'DELETE FROM event_places WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('album'), 'DELETE FROM photo_albums WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('video'), 'DELETE FROM videos WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		// The broadcasts of the rounds, how their tables are streamed, and what was reported from their
		// games: each holds a round by a foreign key, and a round that had any could not be deleted.
		Db::exec(get_label('broadcast'), 'DELETE FROM event_broadcasts WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('broadcast'), 'DELETE FROM event_streams WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('game'), 'DELETE FROM bug_reports WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)'.$del_condition1, $tournament_id);
		Db::exec(get_label('round'), 'DELETE FROM events WHERE tournament_id = ?'.$del_condition2, $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details->rounds_deleted = Db::affected_rows();
		}
		
		// delete tournament
		Db::exec(get_label('series~singular'), 'DELETE FROM series_tournaments WHERE tournament_id = ?', $tournament_id);
		Db::exec(get_label('tournament'), 'DELETE FROM tournaments WHERE id = ?', $tournament_id);
		if (Db::affected_rows() > 0)
		{
			db_log(LOG_OBJECT_TOURNAMENT, 'deleted', $log_details, $tournament_id, $club_id);
		}
		Db::commit();
	}
	
	function delete_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Cancel tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// finish
	//-------------------------------------------------------------------------------------------------------
	function finish_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$now = time();
		
		Db::begin();
		list($club_id, $start_time, $duration, $flags) = Db::record(get_label('tournament'), 'SELECT club_id, start_time, duration, flags FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if (($flags & TOURNAMENT_FLAG_FINISHED) == 0)
		{
			if ($now < $start_time)
			{
				$start_time = $now;
			}
			if ($start_time + $duration > $now)
			{
				$duration = $now - $start_time;
			}
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET start_time = ?, duration = ? WHERE id = ?', $start_time, $duration, $tournament_id);
			// The rounds end with the tournament. A long-term tournament has no rounds - what
			// hangs on it are the events of the club's ordinary days, which keep their own dates
			// the same way they do when its dates are changed by hand in change_op.
			if (($flags & TOURNAMENT_FLAG_LONG_TERM) == 0)
			{
				$query = new DbQuery('SELECT id, start_time, duration FROM events WHERE tournament_id = ?', $tournament_id);
				while ($row = $query->next())
				{
					list($round_id, $round_start, $round_duration) = $row;
					if ($now < $round_start)
					{
						$round_start = $now;
					}
					if ($round_start + $round_duration > $now)
					{
						$round_duration = $now - $round_start;
					}
					Db::exec(get_label('round'), 'UPDATE events SET start_time = ?, duration = ? WHERE id = ?', $round_start, $round_duration, $round_id);
				}
			}
			db_log(LOG_OBJECT_TOURNAMENT, 'finished', null, $tournament_id, $club_id);
		}
		Db::commit();
	}
	
	function finish_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Finish the tournament. After finishing the tournament within one hour players will get all series points for this tournament. Finish tournament functionality lets not to wait until the time expires and get the results quicker.');
		$help->request_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change_player
	//-------------------------------------------------------------------------------------------------------
	function change_player_op()
	{
		global $_lang;
		
		$tournament_id = (int)get_required_param('tournament_id');
		$user_id = (int)get_required_param('user_id');
		$new_user_id = (int)get_optional_param('new_user_id', 0);
		$nickname = get_optional_param('nick', null);
		$changed = false;
		
		list($club_id, $lat, $lon, $tournament_flags) = Db::record(get_label('tournament'), 'SELECT t.club_id, a.lat, a.lon, t.flags FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		if ($user_id <= 0 || $new_user_id <= 0)
		{
			throw new Exc(get_label('Unknown [0]', get_label('player')));
		}
		
		Db::begin();
		if ($user_id != $new_user_id)
		{
			list($user_name, $user_city_id, $user_rating) = Db::record(get_label('user'), 'SELECT nu.name, u.city_id, u.rating FROM users u JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0 WHERE u.id = ?', $new_user_id);
			if ($nickname == null)
			{
				$nickname = $user_name; 
			}
			list($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM event_regs eu JOIN events e ON eu.event_id = e.id WHERE eu.user_id = ? AND e.tournament_id = ?', $new_user_id, $tournament_id);
			if ($count > 0)
			{
				Db::exec(get_label('registration'), 'DELETE FROM event_regs WHERE user_id = ? AND event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $user_id, $tournament_id);
			}
			else
			{
				Db::exec(get_label('registration'), 'UPDATE event_regs eu JOIN events e ON eu.event_id = e.id SET eu.user_id = ?, eu.nickname = ? WHERE eu.user_id = ? AND e.tournament_id = ?', $new_user_id, $nickname, $user_id, $tournament_id);
			}
			$changed = $changed || Db::affected_rows() > 0;
			
			list($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM tournament_regs WHERE user_id = ? AND tournament_id = ?', $new_user_id, $tournament_id);
			if ($count > 0)
			{
				Db::exec(get_label('registration'), 'DELETE FROM tournament_regs WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
			}
			else
			{
				Db::exec(get_label('registration'), 'UPDATE tournament_regs SET user_id = ?, city_id = ?, rating = ? WHERE user_id = ? AND tournament_id = ?', $new_user_id, $user_city_id, $user_rating, $user_id, $tournament_id);
			}
			update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);
			$changed = $changed || Db::affected_rows() > 0;
		}
		else if ($nickname != null)
		{
			Db::exec(get_label('registration'), 'UPDATE event_regs eu JOIN events e ON eu.event_id = e.id SET eu.nickname = ? WHERE eu.user_id = ? AND e.tournament_id = ?', $nickname, $user_id, $tournament_id);
			$changed = $changed || Db::affected_rows() > 0;
		}
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		
		$query = new DbQuery('SELECT id, json, feature_flags FROM games WHERE tournament_id = ?', $tournament_id);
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
			$log_details->tournament_id = $tournament_id;
			$log_details->old_user_id = $user_id;
			$log_details->nickname = $nickname;
			db_log(LOG_OBJECT_USER, 'replaced', $log_details, $new_user_id);
		}
		if ($user_id != $new_user_id)
		{
			$meq = new DbQuery(
				'SELECT id, misc FROM events WHERE tournament_id = ? AND round = 0 AND misc IS NOT NULL',
				$tournament_id);
			while ($mrow = $meq->next())
			{
				list($event_id, $misc_str) = $mrow;
				$misc = json_decode($misc_str);
				if (!isset($misc->seating) || !isset($misc->seating->mapping))
				{
					continue;
				}
				$mapping = (array)$misc->seating->mapping;
				$mapping_changed = false;
				foreach ($mapping as $slot => $uid)
				{
					if ((int)$uid === $user_id)
					{
						$mapping[$slot] = $new_user_id;
						$mapping_changed = true;
						break;
					}
				}
				if ($mapping_changed)
				{
					$misc->seating->mapping = array_values($mapping);
					Db::exec(get_label('event'), 'UPDATE events SET misc = ? WHERE id = ?', $misc, $event_id);
				}
			}
		}
		Db::commit();

		$this->response['user_id'] = $new_user_id;
		$this->response['nickname'] = $nickname;
	}

	function change_player_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Change player on the tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('user_id', 'User id of a player who played on this tournament.');
		$help->request_param('new_user_id', 'If it is different from user_id, player is replaced in this tournament with the player new_user_id.', 'user_id is used.');
		$help->request_param('nick', 'Nickname for this tournament. If it is empty, user name is used.', 'user name is used.');
		
		$help->response_param('user_id', 'New user id.');
		$help->response_param('nickname', 'New nickname.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// rebuild_places
	//-------------------------------------------------------------------------------------------------------
	function rebuild_places_op()
	{
		$tournament_id = (int)get_optional_param('tournament_id', 0);
		
		Db::begin();
		if ($tournament_id > 0)
		{
			list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}
		else
		{
			check_permissions(PERMISSION_ADMIN);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED);
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id IS NOT NULL)');
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}
		db_log(LOG_OBJECT_TOURNAMENT, 'rebuild_places', null, $tournament_id);
		Db::commit();
	}
	
	function rebuild_places_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Schedules tournament places for rebuild. It is needed when in user tournaments view the place taken is wrong.');
		$help->request_param('tournament_id', 'Tournament id to rebuild places.', 'places are rebuilt for all tournaments');
		return $help;
	}
	
	// The id of the team called $team in the tournament, which is made when there is none. A team belongs to
	// one tournament: one of the same name in another tournament is another team.
	private function find_team($tournament_id, $team)
	{
		$query = new DbQuery('SELECT id FROM tournament_teams WHERE name = ? AND tournament_id = ?', $team, $tournament_id);
		if ($row = $query->next())
		{
			list($team_id) = $row;
		}
		else
		{
			Db::exec(get_label('team'), 'INSERT INTO tournament_teams (tournament_id, name) VALUES (?, ?)', $tournament_id, $team);
			list ($team_id) = Db::record(get_label('team'), 'SELECT LAST_INSERT_ID()');
		}
		return $team_id;
	}
	
	// Puts a registered player into the team called $team, made when there is none of that name in the
	// tournament, or out of any team when the name is empty. A team left without players is deleted.
	private function change_team($tournament_id, $user_id, $old_team_id, $team)
	{
		if ($team == null || empty($team))
		{
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET team_id = NULL WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
		}
		else
		{
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET team_id = ? WHERE user_id = ? AND tournament_id = ?', $this->find_team($tournament_id, $team), $user_id, $tournament_id);
		}
		
		list($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM tournament_regs WHERE team_id = ? AND tournament_id = ?', $old_team_id, $tournament_id);
		if ($count <= 0)
		{
			Db::exec(get_label('team'), 'DELETE FROM tournament_teams WHERE id = ?', $old_team_id);
		}
	}
	
	//-------------------------------------------------------------------------------------------------------
	// set_score
	//-------------------------------------------------------------------------------------------------------
	function set_score_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$user_id = (int)get_required_param('user_id');
		$points = (float)get_optional_param('points', 0);
		$bonus_points = get_optional_param('bonus_points', null);
		$shot_points = get_optional_param('shot_points', null);
		$games_count = get_optional_param('games_count', null);
		$team = get_optional_param('team', null);
		if (!is_null($games_count) && $games_count <= 0)
		{
			$games_count = null;
		}
		
		$bp = is_null($bonus_points) ? 0 : $bonus_points;
		$sp = is_null($shot_points) ? 0 : $shot_points;
		
		$main_points = $points - $bp - $sp;
		
		list($club_id, $flags, $team_size) = Db::record(get_label('tournament'), 'SELECT club_id, flags, team_size FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		if (($flags & TOURNAMENT_FLAG_MANUAL_SCORE) == 0)
		{
			throw new Exc(get_label('Scoring for tournament [0] is calculated automatically. Manual editing of the scores is not allowed. Set manual-editing flag first.'));
		}
		
		Db::begin();
		list ($records_count) = Db::record(get_label('score'), 'SELECT COUNT(*) FROM tournament_places WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
		if ($records_count > 0)
		{
			list($place) = Db::record(get_label('score'), 'SELECT place FROM tournament_places WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
			Db::exec(get_label('score'), 'DELETE FROM tournament_places WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
			Db::exec(get_label('score'), 'UPDATE tournament_places SET place = place - 1 WHERE tournament_id = ? AND place > ?', $tournament_id, $place);
		}
		
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id IS NOT NULL)');
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		list($place) = Db::record(get_label('score'), 'SELECT count(*) FROM tournament_places WHERE tournament_id = ? AND (main_points + IFNULL(bonus_points,0) + IFNULL(shot_points,0) - ? > 0.0001 OR (main_points + IFNULL(bonus_points,0) + IFNULL(shot_points,0) - ? > -0.001 AND (IFNULL(bonus_points,0) - ? > 0.0001 OR (IFNULL(bonus_points,0) - ? > -0.001 AND user_id < ?))))', $tournament_id, $points, $points, $bp, $bp, $user_id);
		++$place;
		Db::exec(get_label('score'), 'UPDATE tournament_places SET place = place + 1 WHERE tournament_id = ? AND place >= ?', $tournament_id, $place);
		// A score typed in by hand carries no nominations and no win count, and importance is
		// worked out later by complete_competitions.php. All three are NOT NULL with no default,
		// so a strict MySQL refuses the row unless the zeros are spelled out.
		Db::exec(get_label('score'), 'INSERT INTO tournament_places (tournament_id, user_id, place, main_points, bonus_points, shot_points, games_count, importance, flags, wins) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0)', $tournament_id, $user_id, $place, $main_points, $bonus_points, $shot_points, $games_count);

		$log_details = new stdClass();
		$log_details->tournament_id = $tournament_id;
		$log_details->user_id = $user_id;
		$log_details->main_points = $main_points;
		$log_details->bonus_points = $bonus_points;
		$log_details->shot_points = $shot_points;
		$log_details->games_count = $games_count;
		
		if ($team_size > 1 && !is_null($team))
		{
			// The team of a player is in their registration. The table is typed in without registering
			// anybody, and complete_competitions.php registers the players later - so whoever is put
			// into a team before that is registered here, the same way.
			$team = trim($team);
			$query = new DbQuery('SELECT tr.team_id, t.name FROM tournament_regs tr LEFT OUTER JOIN tournament_teams t ON t.id = tr.team_id WHERE tr.tournament_id = ? AND tr.user_id = ?', $tournament_id, $user_id);
			if ($row = $query->next())
			{
				list ($old_team_id, $old_team) = $row;
			}
			else
			{
				$old_team_id = $old_team = null;
				if ($team != '')
				{
					list ($city_id, $rating) = Db::record(get_label('user'), 'SELECT city_id, rating FROM users WHERE id = ?', $user_id);
					list ($max_reg_order) = Db::record(get_label('registration'), 'SELECT COALESCE(MAX(reg_order), 0) FROM tournament_regs WHERE tournament_id = ?', $tournament_id);
					Db::exec(get_label('registration'), 'INSERT INTO tournament_regs (user_id, tournament_id, flags, city_id, rating, reg_order) VALUES (?, ?, ?, ?, ?, ?)',
						$user_id, $tournament_id, USER_TOURNAMENT_NEW_PLAYER_FLAGS | USER_PERM_PLAYER, $city_id, $rating, (int)$max_reg_order + 1);
				}
			}
			if ($team != (string)$old_team)
			{
				$this->change_team($tournament_id, $user_id, $old_team_id, $team);
				$log_details->team = $team;
			}
		}
		db_log(LOG_OBJECT_USER, 'set score', $log_details, $user_id);
		Db::commit();
	}
	
	function set_score_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Manually add player score for a tournament. Tournament must have no games. This is only for the tournaments where game inforation is missing.');
		
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('user_id', 'User id of a player who played on this tournament.');
		$help->request_param('points', 'Total points of the player. Bonus and shot points are included', '0.');
		$help->request_param('bonus_points', 'Bonus (extra) poinst for the player.', 'null, which is unknown.');
		$help->request_param('shot_points', 'Poinst for being shot first night for the player.', 'null, which is unknown');
		$help->request_param('games_count', 'Number of games played.', 'null, which is unknown');
		$help->request_param('team', 'Team name of the player. Works for team tournaments only. Empty string takes the player out of the team.', 'remains the same.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// remove_score
	//-------------------------------------------------------------------------------------------------------
	function remove_score_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$user_id = (int)get_required_param('user_id');
		
		list($club_id, $flags) = Db::record(get_label('tournament'), 'SELECT club_id, flags FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		if (($flags & TOURNAMENT_FLAG_MANUAL_SCORE) == 0)
		{
			throw new Exc(get_label('Scoring for tournament [0] is calculated automatically. Manual editing of the scores is not allowed. Set manual-editing flag first.'));
		}
		
		Db::begin();
		Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
		list($place) = Db::record(get_label('score'), 'SELECT place FROM tournament_places WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_places WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
		Db::exec(get_label('score'), 'UPDATE tournament_places SET place = place - 1 WHERE tournament_id = ? AND place > ?', $tournament_id, $place);
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id IS NOT NULL)');
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		
		$log_details = new stdClass();
		$log_details->tournament_id = $tournament_id;
		$log_details->user_id = $user_id;
		db_log(LOG_OBJECT_USER, 'removed score', $log_details, $user_id);
		Db::commit();
	}
	
	function remove_score_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Manually remove player score for a tournament. Tournament must have no games. This is only for the tournaments where game inforation is missing.');
		
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('user_id', 'User id of a player who played on this tournament.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// comment
	//-------------------------------------------------------------------------------------------------------
	function comment_op()
	{
		global $_profile, $_lang;
		
		check_permissions(PERMISSION_USER);
		$tournament_id = (int)get_required_param('id');
		$comment = prepare_message(get_required_param('comment'));
		$lang = detect_lang($comment);
		if ($lang == LANG_NO)
		{
			$lang = $_lang;
		}
		
		Db::exec(get_label('comment'), 'INSERT INTO tournament_comments (time, user_id, comment, tournament_id, lang) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?)', $_profile->user_id, $comment, $tournament_id, $lang);
		
		list($tournament_id, $tournament_name_id, $tournament_start_time, $tournament_duration, $tournament_timezone, $tournament_addr) = 
			Db::record(get_label('tournament'), 
				'SELECT e.id, e.name_id, e.start_time, e.duration, c.timezone, a.address FROM tournaments e' .
				' JOIN addresses a ON a.id = e.address_id' . 
				' JOIN cities c ON c.id = a.city_id' . 
				' WHERE e.id = ?', $tournament_id);
		
		// The players registered for the tournament and those who have commented on it, apart from the
		// one who comments now.
		$query = new DbQuery(
			'(SELECT u.id, u.def_lang'.
			' FROM users u' .
			' JOIN tournament_regs tr ON u.id = tr.user_id' .
			' WHERE tr.tournament_id = ?)' .
			' UNION DISTINCT ' .
			' (SELECT DISTINCT u.id, u.def_lang'.
			' FROM users u' .
			' JOIN tournament_comments c ON c.user_id = u.id' .
			' WHERE c.tournament_id = ?)', $tournament_id, $tournament_id);
		while ($row = $query->next())
		{
			list($user_id, $user_lang) = $row;
			if ($user_id == $_profile->user_id)
			{
				continue;
			}
			$text = in_lang($user_lang, function() use ($tournament_name_id, $user_lang, $comment)
			{
				global $_profile;
				return get_label('[0] commented on [1]: [2]',
					notification_name($_profile->user_name),
					notification_name(notification_name_of($tournament_name_id, $user_lang)),
					notification_quote($comment));
			});
			notify($user_id, NOTIFICATION_COMMENT_TOURNAMENT, $tournament_id, $text, 'tournament_info.php?id=' . $tournament_id);
		}
	}
	
	function comment_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Leave a comment on the tournament.');
		$help->request_param('id', 'Tournament id.');
		$help->request_param('comment', 'Comment text.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// payment
	//-------------------------------------------------------------------------------------------------------
	function payment_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$series_id = (int)get_required_param('series_id');
		$payment = get_optional_param('payment', null);
		$not_payed = get_optional_param('not_payed', null);
		
		Db::begin();
		list($club_id, $league_id, $series_club_id, $series_fee, $old_series_flags, $old_payment, $num_players) = Db::record(get_label('tournament'),
			'SELECT t.club_id, s.league_id, s.club_id, s.fee, st.flags, st.fee, t.num_players'.
			' FROM series_tournaments st'.
			' JOIN series s ON s.id = st.series_id'.
			' JOIN tournaments t ON t.id = st.tournament_id'.
			' WHERE st.series_id = ? AND st.tournament_id = ?', $series_id, $tournament_id);
		// $club_id is the club running the tournament; the series may be owned by a different one.
		check_series_permissions(new SeriesOwner($league_id, $series_club_id), $series_id);
		if (is_null($payment))
		{
			$payment = (int)$old_payment;
		}
		else if ($payment < 0)
		{
			$payment = null;
		}
		else
		{
			$payment = (int)$payment;
		}
		if (!is_null($payment) && $payment == $num_players * $series_fee)
		{
			$payment = null;
		}
		
		$series_flags = $old_series_flags;
		if (!is_null($not_payed))
		{
			if ($not_payed)
			{
				$series_flags |= SERIES_TOURNAMENT_FLAG_NOT_PAYED;
			}
			else
			{
				$series_flags &= ~SERIES_TOURNAMENT_FLAG_NOT_PAYED;
			}
		}
		Db::exec(get_label('tournament'), 'UPDATE series_tournaments SET flags = ?, fee = ? WHERE tournament_id = ? AND series_id = ?', $series_flags, $payment, $tournament_id, $series_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			$log_details->series_id = $series_id;
			if ($payment != $old_payment)
			{
				$log_details->payment = $payment;
			}
			if ($series_flags != $old_series_flags)
			{
				$log_details->flags = $series_flags;
			}
			db_log(LOG_OBJECT_TOURNAMENT, 'payment changed', $log_details, $tournament_id, $club_id);
		}
		Db::commit();
	}
	
	function payment_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Finish the tournament. After finishing the tournament within one hour players will get all series points for this tournament. Finish tournament functionality lets not to wait until the time expires and get the results quicker.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('series_id', 'Series id.');
		$help->request_param('payment', 'How much the organizers payed to the series league. Currency of the series is used. Send negative value for the default payment = series_fee * number_of_players', 'payment remains the same');
		$help->request_param('not_payed', '0 if everything is ok with the tournament; 1 if there is no payment. In case of 1 the results won\'t count in the series.', 'remains the same');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// add_registration
	//-------------------------------------------------------------------------------------------------------
	function add_registration_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != null)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$tournament_id = (int)get_required_param('tournament_id');
		$team = get_optional_param('team', null);
		$city_id = (int)get_optional_param('city_id', 0);
		$flags = (int)get_optional_param('access_flags', USER_PERM_PLAYER) & USER_PERM_MASK;
		if ($flags == 0)
		{
			throw new Exc(get_label('Please choose at least one role for the user.'));
		}
		$flags += USER_TOURNAMENT_NEW_PLAYER_FLAGS;
		if (isset($_REQUEST['exhibition']) && (int)$_REQUEST['exhibition'])
		{
			$flags |= USER_FLAG_EXHIBITION_PLAYER;
		}
		if (isset($_REQUEST['substitute']) && (int)$_REQUEST['substitute'])
		{
			$flags |= USER_FLAG_SUBSTITUTE;
		}
		
		Db::begin();
		list ($user_city_id, $user_rating, $user_club_id) = Db::record(get_label('user'), 'SELECT city_id, rating, club_id FROM users WHERE id = ?', $user_id);
		if ($city_id == null)
		{
			$city_id = $user_city_id;
		}
		else if ($city_id != $user_city_id && is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $user_club_id))
		{
			Db::exec(get_label('city'), 'UPDATE users SET city_id = ? WHERE id = ?', $city_id, $user_id);
		}
		
		list($club_id, $lat, $lon, $tournament_flags, $team_size) = Db::record(get_label('tournament'), 'SELECT t.club_id, a.lat, a.lon, t.flags, t.team_size FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);

		$manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if (!$manager)
		{
			if ($user_id == $owner_id)
			{
				// Applying is asking to play or to referee. Managing the tournament, and whether the
				// player counts in the standings and in the series, are for the organizers to give.
				$flags &= ~((USER_PERM_MASK & ~(USER_PERM_PLAYER | USER_PERM_REFEREE)) | USER_FLAG_EXHIBITION_PLAYER | USER_FLAG_SUBSTITUTE);
				if (($flags & USER_PERM_MASK) == 0)
				{
					throw new Exc(get_label('Please choose at least one role for the user.'));
				}
				$flags |= USER_TOURNAMENT_FLAG_NOT_ACCEPTED;
			}
			else
			{
				no_permission();
			}
		}

		// Added on an empty row of the table of players or of referees: the person is put on that
		// row - see tournament_reg_places(). Everybody else is written down where they are first, so
		// that nobody moves. Only a manager places anybody, and the players of a team tournament
		// have no places.
		$slots = array();
		if (($flags & USER_TOURNAMENT_FLAG_NOT_ACCEPTED) == 0)
		{
			foreach (array(USER_PERM_PLAYER, USER_PERM_REFEREE) as $role)
			{
				$slot = (int)get_optional_param(tournament_reg_slot_column($role), 0);
				if ($slot > 0 && ($flags & $role) != 0 && ($role != USER_PERM_PLAYER || $team_size <= 1))
				{
					pin_tournament_reg_places($tournament_id, $role);
					$slots[$role] = $slot;
				}
			}
		}
		
		$query = new DbQuery('SELECT t.id, t.name, u.flags, u.city_id, u.rating FROM tournament_regs u LEFT OUTER JOIN tournament_teams t ON u.team_id = t.id WHERE u.user_id = ? AND u.tournament_id = ?', $user_id, $tournament_id);
		$row = $query->next();
		if ($row && !$manager)
		{
			// Registered already: applying again changes nothing - neither takes a role, nor drops the
			// one accepted back to an application.
			$flags = (int)$row[2];
		}
		// The chief referee and the video referee: as the request says, or as they were.
		$flags = tournament_referee_roles($row ? ($flags | ((int)$row[2] & USER_TOURNAMENT_FLAG_APPEAL_REFEREES)) : $flags, $club_id, $tournament_id);
		if ($row)
		{
			list($old_team_id, $old_team, $old_flags, $old_city_id, $old_rating) = $row;
			if ($team_size > 1 && $team != $old_team)
			{
				$this->change_team($tournament_id, $user_id, $old_team_id, $team);
			}
			if ($flags != $old_flags || $city_id != $old_city_id || $old_rating != $user_rating)
			{
				Db::exec(get_label('registration'), 'UPDATE tournament_regs SET flags = ?, city_id = ?, rating = ? WHERE user_id = ? AND tournament_id = ?', $flags, $city_id, $user_rating, $user_id, $tournament_id);
			}
		}
		else if ($team_size > 1)
		{
			$team_id = null;
			if ($team != null && !empty($team))
			{
				$team_id = $this->find_team($tournament_id, $team);
			}
			list($max_reg_order) = Db::record(get_label('registration'), 'SELECT COALESCE(MAX(reg_order), 0) FROM tournament_regs WHERE tournament_id = ?', $tournament_id);
			Db::exec(get_label('registration'), 'INSERT INTO tournament_regs (user_id, tournament_id, flags, team_id, city_id, rating, reg_order) values (?, ?, ?, ?, ?, ?, ?)', $user_id, $tournament_id, $flags, $team_id, $city_id, $user_rating, (int)$max_reg_order + 1);
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			if ($team_id != null)
			{
				$log_details->team = $team;
			}
			db_log(LOG_OBJECT_USER, 'joined tournament', $log_details, $user_id, $club_id);
		}
		else
		{
			list($max_reg_order) = Db::record(get_label('registration'), 'SELECT COALESCE(MAX(reg_order), 0) FROM tournament_regs WHERE tournament_id = ?', $tournament_id);
			Db::exec(get_label('registration'), 'INSERT INTO tournament_regs (user_id, tournament_id, flags, city_id, rating, reg_order) values (?, ?, ?, ?, ?, ?)', $user_id, $tournament_id, $flags, $city_id, $user_rating, (int)$max_reg_order + 1);
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			db_log(LOG_OBJECT_USER, 'joined tournament', $log_details, $user_id, $club_id);
		}
		set_tournament_chief_referee($tournament_id, $user_id, $flags);
		foreach ($slots as $role => $slot)
		{
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET ' . tournament_reg_slot_column($role) . ' = ? WHERE tournament_id = ? AND user_id = ?', $slot, $tournament_id, $user_id);
		}
		
		update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);
		sync_seating_mapping($tournament_id);

		// If exhibition-player flag is set, invalidate scoring cache and re-run tournament.
		if (($flags & USER_FLAG_EXHIBITION_PLAYER) != 0)
		{
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
		}

		// A substitute leaves the tournament alone and only changes what the series make of it,
		// so only they are asked to rebuild - the same as edit_registration does.
		if (($flags & USER_FLAG_SUBSTITUTE) != 0)
		{
			Db::exec(get_label('series~singular'),
				'UPDATE series s JOIN series_tournaments st ON st.series_id = s.id SET s.flags = s.flags | ' . SERIES_FLAG_DIRTY .
				' WHERE st.tournament_id = ?', $tournament_id);
		}
		Db::commit();

		$this->response['tournament_id'] = $tournament_id;
		$this->response['user_id'] = $user_id;

		if ($flags & USER_TOURNAMENT_FLAG_NOT_ACCEPTED)
		{
			echo get_label('You application is submitted. The tournament organizers will review your application and contact you if necessary.');
		}
	}
	
	function add_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Register user to the tournament.');
		$help->request_param('user_id', 'User id. If the user is a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('city_id', 'City where this user lives. If the caller is authorized to change user profile, this city becomes the user home city.', 'The city from user profile is used.');
		$help->response_param('team', 'Team name for this user. Works for team tournaments only.', 'user is registered without a team.');
		$help->response_param('access_flags', 'A bit-set of user permissions for this toournament. 1 - player; 2 - referee; 4 - manager. A user applying by themselves asks to play or to referee only; managing, exhibition and substitute are for the managers to give. A user registered already who applies again changes nothing.', '1 - player.');
		$help->request_param('exhibition', 'Exhibition-player flag. 1 to mark. Excludes the player from tournament standings and series scoring while their games still count in overall statistics.', 'not set.');
		$help->request_param('substitute', 'Substitute flag. 1 to mark. The player is shown in the tournament standings, but the tournament does not count for them in any series.', 'not set.');
		$help->request_param('player_slot', 'The row of the table of players, counted from 1, to put the player on. The players already registered stay where they are. Managers only; not in a team tournament.', 'the first free row.');
		$help->request_param('referee_slot', 'The row of the table of referees, counted from 1, to put the referee on. The referees already registered stay where they are. Managers only.', 'the first free row.');
		$help->request_param('chief_referee', 'Chief referee of the tournament. 1 to mark. Managers only, and only for a referee. A tournament has one chief referee: marking one unmarks the one before. An appeal against the decline of an objection to a game goes to the chief referee and the video referees, and only they decide it.', 'not set; when the user is registered already, remains the same.');
		$help->request_param('video_referee', 'Video referee of the tournament. 1 to mark. Managers only, and only for a referee. There may be any number of them; see chief_referee.', 'not set; when the user is registered already, remains the same.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// edit_registration
	//-------------------------------------------------------------------------------------------------------
	function edit_registration_op()
	{
		global $_profile, $_lang;
		
		$owner_id = 0;
		if ($_profile != null)
		{
			$owner_id = $_profile->user_id;
		}
		
		$tournament_id = (int)get_required_param('tournament_id');
		$user_id = (int)get_optional_param('user_id', $owner_id);
		
		Db::begin();
		list($club_id, $lat, $lon, $tournament_flags, $team_size) = Db::record(get_label('tournament'), 'SELECT t.club_id, a.lat, a.lon, t.flags, t.team_size FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $user_id, $club_id, $tournament_id);

		list ($old_team_id, $old_team, $old_city_id, $old_city_name, $user_club_id, $old_flags) = Db::record(get_label('user'),
			'SELECT tu.team_id, t.name, tu.city_id, n.name, u.club_id, tu.flags'.
			' FROM tournament_regs tu'.
			' JOIN users u ON u.id = tu.user_id'.
			' LEFT OUTER JOIN tournament_teams t ON t.id = tu.team_id AND t.tournament_id = tu.tournament_id'.
			' JOIN cities c ON c.id = tu.city_id'.
			' JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0'.
			' WHERE tu.tournament_id = ? AND tu.user_id = ?', $tournament_id, $user_id);
		$team = get_optional_param('team', $old_team);
		$city_id = (int)get_optional_param('city_id', $old_city_id);
		$flags = (int)get_optional_param('access_flags', ($old_flags & USER_PERM_MASK)) & USER_PERM_MASK;
		// A player editing their own registration changes the city and the team. Of the roles they can
		// only give up the ones they have - up to leaving the tournament -, never take one; the roles,
		// and whether they count in the standings and in the series, are the organizers' to give.
		$manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if (!$manager)
		{
			$flags &= $old_flags;
		}
		// A role given up gives up its place in its table too - see tournament_reg_places().
		foreach (array(USER_PERM_PLAYER, USER_PERM_REFEREE) as $role)
		{
			if (($flags & $role) == 0)
			{
				Db::exec(get_label('registration'), 'UPDATE tournament_regs SET ' . tournament_reg_slot_column($role) . ' = NULL WHERE tournament_id = ? AND user_id = ?', $tournament_id, $user_id);
			}
		}
		if ($flags == 0)
		{
			Db::exec(get_label('registration'), 'DELETE FROM tournament_regs WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
			update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);
			sync_seating_mapping($tournament_id);

			// If the removed registration was an exhibition player, invalidate scoring cache
			// and re-run tournament so standings reflect the change.
			if (($old_flags & USER_FLAG_EXHIBITION_PLAYER) != 0)
			{
				Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
			}
			Db::commit();
			$this->response['tournament_id'] = $tournament_id;
			$this->response['user_id'] = $user_id;
			return;
		}
		$flags += ($old_flags & ~USER_PERM_MASK);

		if ($manager && isset($_REQUEST['exhibition']))
		{
			if ((int)$_REQUEST['exhibition'])
			{
				$flags |= USER_FLAG_EXHIBITION_PLAYER;
			}
			else
			{
				$flags &= ~USER_FLAG_EXHIBITION_PLAYER;
			}
		}

		if ($manager && isset($_REQUEST['substitute']))
		{
			if ((int)$_REQUEST['substitute'])
			{
				$flags |= USER_FLAG_SUBSTITUTE;
			}
			else
			{
				$flags &= ~USER_FLAG_SUBSTITUTE;
			}
		}
		$flags = tournament_referee_roles($flags, $club_id, $tournament_id);

		if ($city_id != $old_city_id || $flags != $old_flags)
		{
			set_tournament_chief_referee($tournament_id, $user_id, $flags);
			if (is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $user_club_id))
			{
				Db::exec(get_label('city'), 'UPDATE users SET city_id = ? WHERE id = ?', $city_id, $user_id);
			}
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET city_id = ?, flags = ? WHERE user_id = ? AND tournament_id = ?', $city_id, $flags, $user_id, $tournament_id);
			update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);

			// If exhibition flag flipped, invalidate scoring cache and re-run tournament.
			if ((($flags ^ $old_flags) & USER_FLAG_EXHIBITION_PLAYER) != 0)
			{
				Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
			}

			// Out of series leaves the tournament alone and only changes what the series make
			// of it, so only they are asked to rebuild.
			if ((($flags ^ $old_flags) & USER_FLAG_SUBSTITUTE) != 0)
			{
				Db::exec(get_label('series~singular'),
					'UPDATE series s JOIN series_tournaments st ON st.series_id = s.id SET s.flags = s.flags | ' . SERIES_FLAG_DIRTY .
					' WHERE st.tournament_id = ?', $tournament_id);
			}
		}
		
		if ($team_size > 1 && $team != $old_team)
		{
			$this->change_team($tournament_id, $user_id, $old_team_id, $team);
		}
		sync_seating_mapping($tournament_id);
		Db::commit();
	}

	function edit_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Edit user registration.');
		$help->request_param('user_id', 'User id. If the user is a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('city_id', 'City where this user lives. If the caller is authorized to change user profile, this city becomes the user home city.', 'the city is not changed.');
		$help->response_param('team', 'Team name for this user. Works for team tournaments only.', 'user is registered without a team.');
		$help->response_param('access_flags', 'A bit-set of user permissions for this toournament. 1 - player; 2 - referee; 4 - manager. A user editing their own registration can only give up the roles they have; exhibition and substitute they can not change.', 'remain the same.');
		$help->request_param('exhibition', 'Exhibition-player flag. 1 to mark, 0 to unmark. Excludes the player from tournament standings and series scoring while their games still count in overall statistics.', 'remain the same.');
		$help->request_param('chief_referee', 'Chief referee of the tournament. 1 to mark, 0 to unmark. Managers only, and only for a referee. A tournament has one chief referee: marking one unmarks the one before. An appeal against the decline of an objection to a game goes to the chief referee and the video referees, and only they decide it.', 'remain the same.');
		$help->request_param('video_referee', 'Video referee of the tournament. 1 to mark, 0 to unmark. Managers only, and only for a referee. There may be any number of them; see chief_referee.', 'remain the same.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// remove_registration
	//-------------------------------------------------------------------------------------------------------
	function remove_registration_op()
	{
		global $_profile;
		
		$owner_id = 0;
		if ($_profile != null)
		{
			$owner_id = $_profile->user_id;
		}
		
		$user_id = (int)get_optional_param('user_id', $owner_id);
		$tournament_id = (int)get_required_param('tournament_id');
		
		Db::begin();
		list($club_id, $lat, $lon, $tournament_flags) = Db::record(get_label('tournament'), 'SELECT t.club_id, a.lat, a.lon, t.flags FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $user_id, $club_id, $tournament_id);
		
		list($team_id, $reg_flags) = Db::record(get_label('registration'), 'SELECT team_id, flags FROM tournament_regs WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
		Db::exec(get_label('registration'), 'DELETE FROM tournament_regs WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			db_log(LOG_OBJECT_USER, 'left tournament', $log_details, $user_id, $club_id);

			update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);

			// If the removed registration was an exhibition player, invalidate scoring cache
			// and re-run tournament so standings include the player's games.
			if (($reg_flags & USER_FLAG_EXHIBITION_PLAYER) != 0)
			{
				Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
				Db::exec(get_label('tournament'), 'UPDATE tournaments SET flags = flags & ~' . TOURNAMENT_FLAG_FINISHED . ' WHERE id = ?', $tournament_id);
			}
		}
		if (!is_null($team_id))
		{
			list($count) = Db::record(get_label('registration'), 'SELECT count(*) FROM tournament_regs WHERE team_id = ? AND tournament_id = ?', $team_id, $tournament_id);
			if ($count <= 0)
			{
				Db::exec(get_label('team'), 'DELETE FROM tournament_teams WHERE id = ?', $team_id);
			}
		}
		sync_seating_mapping($tournament_id);
		Db::commit();

		$this->response['tournament_id'] = $tournament_id;
		$this->response['user_id'] = $user_id;
	}

	function remove_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Remove user from the registrations to the tournament.');
		$help->request_param('user_id', 'User id. If the user is not a member already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('tournament_id', 'Tournament id.');
		return $help;
	}
	
	//-------------------------------------------------------------------------------------------------------
	// accept_registration
	//-------------------------------------------------------------------------------------------------------
	function accept_registration_op()
	{
		global $_profile, $_lang;
		
		$user_id = (int)get_required_param('user_id');
		$tournament_id = (int)get_required_param('tournament_id');
		
		Db::begin();
		list($club_id, $tournament_name_id, $lat, $lon, $tournament_flags) = Db::record(get_label('tournament'), 'SELECT t.club_id, t.name_id, a.lat, a.lon, t.flags FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		// Not joined with the name in the user's def_lang: a user whose def_lang is no one language (0)
		// has none in it, and the query found nobody - their application could not be accepted at all.
		list ($user_id, $user_name_id, $user_lang) = Db::record(get_label('user'), 'SELECT id, name_id, def_lang FROM users WHERE id = ?', $user_id);
		
		Db::exec(get_label('registration'), 'UPDATE tournament_regs SET flags = flags & '.~USER_TOURNAMENT_FLAG_NOT_ACCEPTED.' WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
		if (Db::affected_rows() > 0)
		{
			$log_details = new stdClass();
			$log_details->tournament_id = $tournament_id;
			db_log(LOG_OBJECT_USER, 'accepted for tournament', $log_details, $user_id, $club_id);
			
			update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);
		}
		else
		{
			throw new Exc(get_label('User [0] did not apply for the tournament.', notification_name_of($user_name_id, $_lang)));
		}
		sync_seating_mapping($tournament_id);

		$tournament_name = notification_name_of($tournament_name_id, $user_lang);
		$text = in_lang($user_lang, function() use ($tournament_name)
		{
			return get_label('Your application for [0] has been accepted.', notification_name($tournament_name));
		});
		notify($user_id, NOTIFICATION_TOURNAMENT_REG_ACCEPTED, $tournament_id, $text, 'tournament_info.php?id=' . $tournament_id);
		Db::commit();
		
		$this->response['tournament_id'] = $tournament_id;
		$this->response['user_id'] = $user_id;
	}
	
	function accept_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Accept user application for the tournament participation.');
		$help->request_param('user_id', 'User id. If the user is accepted already success is returned anyway.', 'the one who is making request is used.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// rollback_registration
	//-------------------------------------------------------------------------------------------------------
	function rollback_registration_op()
	{
		$user_id = (int)get_required_param('user_id');
		$tournament_id = (int)get_required_param('tournament_id');

		list($club_id, $lat, $lon, $tournament_flags) = Db::record(get_label('tournament'), 'SELECT t.club_id, a.lat, a.lon, t.flags FROM tournaments t JOIN addresses a ON a.id = t.address_id WHERE t.id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);

		Db::exec(get_label('registration'), 'UPDATE tournament_regs SET flags = flags | ' . USER_TOURNAMENT_FLAG_NOT_ACCEPTED . ' WHERE user_id = ? AND tournament_id = ?', $user_id, $tournament_id);
		update_tournament_stats($tournament_id, $lat, $lon, $tournament_flags);
		sync_seating_mapping($tournament_id);

		$this->response['tournament_id'] = $tournament_id;
		$this->response['user_id'] = $user_id;
	}

	function rollback_registration_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Move an accepted registration back to the not-confirmed state.');
		$help->request_param('user_id', 'User id.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('user_id', 'User id.');
		$help->response_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// refresh_table
	//-------------------------------------------------------------------------------------------------------
	function refresh_table_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		list ($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);

		Db::begin();
		Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::commit();
	}
	
	function refresh_table_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE, 'Delete the cached tournament table.');
		$help->request_param('tournament_id', 'Tournament id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// create_user
	//-------------------------------------------------------------------------------------------------------
	// An account for a player of a tournament being imported from another site who has none here yet
	// (include/tournament_source.php). It is the managers of the tournament who make it, and it joins
	// the club of the tournament - which is why the tournament is what is sent, not a club.
	function create_user_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		list ($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		
		$name = trim(get_required_param('name'));
		$email = trim(get_required_param('email'), '');
		
		Db::begin();
		$city_id = get_optional_param('city_id', 0);
		if ($city_id <= 0)
		{
			$country_id = get_optional_param('country_id', 0);
			if ($country_id <= 0)
			{
				$country = trim(get_required_param('country'));
				if (empty($country))
				{
					throw new Exc(get_label('Please enter country.'));
				}
				$country_id = retrieve_country_id($country);
			}
			
			$city = trim(get_required_param('city'));
			if (empty($city))
			{
				throw new Exc(get_label('Please enter city.'));
			}
			$city_id = retrieve_city_id($city, $country_id, get_timezone());
		}
		
		$names = new Names(0, get_label('user name'), 'users', 0, new SQL(' AND o.city_id = ?', $city_id));
		$user_id = create_user($names, $email, $club_id, $city_id);					
		Db::commit();
		
		$this->response['id'] = $user_id;
	}
	
	function create_user_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Create an account for a player of a tournament who has none. The account joins the club of the tournament.');
		$help->request_param('tournament_id', 'Tournament id.');
		Names::help($help, 'User', false);
		$help->request_param('email', 'Account email. Currently it does not have to be unique.', 'user without email is created');
		$help->request_param('country_id', 'Country id.', 'remains the same unless <q>country</q> is set');
		$help->request_param('country', 'Country name. An alternative to <q>country_id</q>. It is used only if <q>country_id</q> is not set.', 'remains the same unless <q>country_id</q> is set');
		$help->request_param('city_id', 'City id.', 'remains the same unless <q>city</q> is set');
		$help->request_param('city', 'City name. An alternative to <q>city_id</q>. It is used only if <q>city_id</q> is not set.', 'remains the same unless <q>city_id</q> is not set');

		$help->response_param('id', 'The id of the new account.');
		return $help;
	}
	

	//-------------------------------------------------------------------------------------------------------
	// set_scheme
	//-------------------------------------------------------------------------------------------------------
	function set_scheme_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$rounds = json_decode(get_required_param('rounds'));
		$team_size = max(1, (int)get_optional_param('team_size', 1));

		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);

		Db::begin();

		// A seating is built for one team size, which its hash records, so changing it invalidates
		// every round's seating at once - not only the rounds whose numbers were edited.
		list($old_team_size) = Db::record(get_label('tournament'), 'SELECT team_size FROM tournaments WHERE id = ?', $tournament_id);
		$team_size_changed = (max(1, (int)$old_team_size) != $team_size);

		$main_players = null;
		$cleared = 0;
		$weight_changed = false;
		foreach ($rounds as $round)
		{
			$event_id = (int)$round->event_id;
			$players  = isset($round->players) && $round->players > 0 ? (int)$round->players : null;
			$tables   = isset($round->tables)  && $round->tables  > 0 ? (int)$round->tables  : null;
			$games    = isset($round->games)   && $round->games   > 0 ? (int)$round->games   : null;

			// The weight of the points of the round and its tournament group are kept in its
			// scoring options, see tournament_round_scoring_options().
			if (isset($round->weight) || isset($round->group))
			{
				$query = new DbQuery('SELECT scoring_options FROM events WHERE id = ? AND tournament_id = ?', $event_id, $tournament_id);
				if ($row = $query->next())
				{
					$ops = json_decode($row[0]);
					if (!is_object($ops))
					{
						$ops = new stdClass();
					}
					$old_ops = json_encode($ops);
					if (isset($round->weight))
					{
						$weight = (float)$round->weight;
						$weight = ($weight > 0) ? $weight : 1;
						unset($ops->weight);
						if (abs($weight - 1) > 0.0001)
						{
							$ops->weight = $weight;
						}
					}
					if (isset($round->group))
					{
						$group = normalize_tournament_group($round->group, 0);
						unset($ops->group);
						if ($group != '')
						{
							$ops->group = $group;
						}
					}
					if (json_encode($ops) != $old_ops)
					{
						Db::exec(get_label('round'), 'UPDATE events SET scoring_options = ? WHERE id = ?', json_encode($ops), $event_id);
						$weight_changed = true;
					}
				}
			}

			// Read the scheme this round had before overwriting it, so the seating can be judged
			// against what actually changed. Fetched rather than required: the update below has
			// always ignored an event that is not this tournament's, and asking for the row
			// outright would turn that from a no-op into a failed save.
			$old = (new DbQuery('SELECT players, tables, games FROM events WHERE id = ? AND tournament_id = ?',
				$event_id, $tournament_id))->next();
			if (!$old)
			{
				continue;
			}

			Db::exec(get_label('event'), 'UPDATE events SET players = ?, tables = ?, games = ? WHERE id = ? AND tournament_id = ?', $players, $tables, $games, $event_id, $tournament_id);

			// The seating stored on this round was made for the old scheme. Keeping it would seat
			// people by a scheme nobody is running any more.
			if ($team_size_changed)
			{
				if (clear_event_seating($event_id)) { ++$cleared; }
			}
			else if (clear_event_seating_on_scheme_change($event_id,
				array($old[0], $old[1], $old[2]), array($players, $tables, $games)))
			{
				++$cleared;
			}

			if (isset($round->is_main) && $round->is_main && !is_null($players))
			{
				$main_players = $players;
			}
		}

		Db::exec(get_label('tournament'), 'UPDATE tournaments SET team_size = ? WHERE id = ?', $team_size, $tournament_id);
		if (!is_null($main_players))
		{
			Db::exec(get_label('tournament'), 'UPDATE tournaments SET num_players = ? WHERE id = ?', $main_players, $tournament_id);
		}
		if ($weight_changed)
		{
			Db::exec(get_label('score'), 'DELETE FROM event_scores_cache WHERE event_id IN (SELECT id FROM events WHERE tournament_id = ?)', $tournament_id);
			Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		}

		Db::commit();

		// The page reloads after this, so the rounds whose seating went are visible straight
		// away; the count is here so a caller that is not the page can see it happened.
		$this->response['seatings_cleared'] = $cleared;
	}

	function set_scheme_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, 'Set players/tables/games scheme for all tournament rounds at once. Also updates tournament num_players from the main round.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('rounds', 'JSON array of round objects: [{event_id, players, tables, games, weight, group, is_main}, ...]. <q>weight</q> is what the points of the round are multiplied by; without it the weight stays as it is. <q>group</q> is the tournament group of the round: "pre", "main", "final", or "" for none; the stats the scoring needs, like the first night kill rate, are counted over each group apart. Without it the group stays as it is.');
		$help->request_param('team_size', 'Team size. Defaults to 1 (individual tournament). If > 1, the tournament is a team tournament.', '1');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// add_round
	//-------------------------------------------------------------------------------------------------------
	// The next round of the scheme: the main round when the tournament has none, otherwise a rung of
	// the playoff before the ones it has - the final first, then the semi-final, and so on.
	function add_round_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');

		Db::begin();
		list($club_id, $address_id, $start, $duration, $langs, $notes, $fee, $currency_id, $scoring_id, $scoring_version, $scoring_options, $rules_code, $flags) = Db::record(get_label('tournament'),
			'SELECT club_id, address_id, start_time, duration, langs, notes, fee, currency_id, scoring_id, scoring_version, scoring_options, rules, flags FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if ($flags & TOURNAMENT_FLAG_LONG_TERM)
		{
			throw new Exc(get_label('A long-term tournament has no rounds.'));
		}

		$has_main = false;
		$playoff = 0;
		$query = new DbQuery('SELECT round FROM events WHERE tournament_id = ?', $tournament_id);
		while ($row = $query->next())
		{
			$r = (int)$row[0];
			if ($r == 0)
			{
				$has_main = true;
			}
			else
			{
				$playoff = max($playoff, $r);
			}
		}
		$round_num = $has_main ? $playoff + 1 : 0;
		$players = ($round_num == 1) ? 10 : null;
		$tables = ($round_num == 1) ? 1 : null;

		$ops = tournament_round_scoring_options($round_num, json_decode($scoring_options), 1);
		$this->response['event_id'] = create_tournament_round($address_id, $club_id, $start, $start + $duration, $notes, $langs, $fee, $currency_id, $scoring_id, $scoring_version, json_encode($ops), $tournament_id, $rules_code, $round_num, $flags, $players, $tables, null);
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::commit();
		$this->response['round'] = $round_num;
	}

	function add_round_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Add a round to a tournament that is not long-term. It is the main round when the tournament has none, otherwise the rung of the playoff before the ones it has: the final, then the semi-final, then the quarter-final, and so on.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->response_param('event_id', 'The id of the round.');
		$help->response_param('round', 'Its number: 0 - the main round, 1 - the final, 2 - the semi-final, and so on.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_round
	//-------------------------------------------------------------------------------------------------------
	// A round nothing has been played in. The playoff keeps going all the way down to the final, so
	// the rungs before a deleted one move one step nearer the end: deleting the semi-final makes the
	// quarter-final the semi-final.
	function delete_round_op()
	{
		global $_lang;

		$event_id = (int)get_required_param('event_id');

		Db::begin();
		list($tournament_id, $round_num) = Db::record(get_label('round'), 'SELECT tournament_id, round FROM events WHERE id = ? AND tournament_id IS NOT NULL', $event_id);
		$round_num = (int)$round_num;
		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);

		delete_tournament_round($event_id);
		if ($round_num > 0)
		{
			$query = new DbQuery('SELECT e.id, e.round, n.name FROM events e JOIN names n ON n.id = e.name_id AND (n.langs & '.$_lang.') <> 0 WHERE e.tournament_id = ? AND e.round > ? ORDER BY e.round', $tournament_id, $round_num);
			while ($row = $query->next())
			{
				list($id, $r, $name) = $row;
				list($games_count) = Db::record(get_label('game'), 'SELECT count(*) FROM games WHERE event_id = ?', $id);
				if ($games_count > 0)
				{
					throw new Exc(get_label('Unable to delete [0] because it has already started.', $name));
				}
				Db::exec(get_label('round'), 'UPDATE events SET round = ?, name_id = ? WHERE id = ?', $r - 1, get_round_name_id($r - 1), $id);
			}
		}
		Db::exec(get_label('score'), 'DELETE FROM tournament_scores_cache WHERE tournament_id = ?', $tournament_id);
		Db::commit();
	}

	function delete_round_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Delete a round of a tournament, with its registrations and broadcasts. A round that has games, photos or videos can not be deleted. The playoff keeps going down to the final: the rungs before the deleted one move one step nearer the end, so deleting the semi-final makes the quarter-final the semi-final.');
		$help->request_param('event_id', 'The id of the round.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// apply_schema
	//-------------------------------------------------------------------------------------------------------
	function apply_schema_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$schema_id = (int)get_optional_param('schema_id', 0);

		Db::begin();
		list($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id);
		if ($schema_id > 0)
		{
			list($scheme, $rules_id, $rules_league_id, $scoring_id, $normalizer_id) = Db::record(get_label('tournament schema'),
				'SELECT ' . TOURNAMENT_SCHEMA_COLUMNS . ' FROM league_tournament_schemas WHERE id = ?', $schema_id);
			$schema = tournament_schema_from_row($scheme, $rules_id, $rules_league_id, $scoring_id, $normalizer_id);
		}
		else
		{
			$schema = get_required_param('schema');
		}
		apply_tournament_schema($tournament_id, $schema);
		Db::commit();
	}

	function apply_schema_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, 'Set a tournament up by a tournament schema: its rounds and the weight of their points, the rules, the scoring system and its options, the normalizer, the special awards, the hiding of the table, and whether it is long-term. The rounds the tournament already has are kept where the schema has a round with the same number; the rest are deleted. Nothing remembers which schema it was. A tournament that has games can not take a schema.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('schema_id', 'Id of a tournament schema of a league - see <a href="tournament_schema.php?help">tournament_schema.php</a>.', '<q>schema</q> must be set.');
		$help->request_param('schema', 'The schema itself, as json - the same object <a href="tournament_schema.php?help">tournament_schema.php</a> takes. Used only without <q>schema_id</q>.', '<q>schema_id</q> must be set.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// move_registration_up
	//-------------------------------------------------------------------------------------------------------
	function move_registration_up_op()
	{
		$tournament_id = (int)get_required_param('tournament_id');
		$flags_filter  = (int)get_required_param('flags_filter');
		$raw_team_id   = get_optional_param('team_id', null);
		$team_id       = ($raw_team_id !== null) ? (int)$raw_team_id : null;

		list($club_id, $team_size) = Db::record(get_label('tournament'), 'SELECT club_id, team_size FROM tournaments WHERE id = ?', $tournament_id);
		check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, $club_id, $tournament_id);

		// The players of an individual tournament and the referees have places - see
		// tournament_reg_places(): one goes up a place, and whoever is there, if anybody, comes
		// down to theirs. Everybody is written down where they are first, so that nobody else moves.
		$column = ($flags_filter == USER_PERM_REFEREE || ($flags_filter == USER_PERM_PLAYER && $team_size <= 1)) ? tournament_reg_slot_column($flags_filter) : NULL;
		if (!is_null($column))
		{
			$user_id = (int)get_required_param('user_id');
			$places = tournament_reg_current_places($tournament_id, $flags_filter);
			if (!isset($places[$user_id]) || $places[$user_id] <= 1)
			{
				return;
			}
			$place = $places[$user_id];
			$other_id = array_search($place - 1, $places, true);
			Db::begin();
			pin_tournament_reg_places($tournament_id, $flags_filter);
			if ($other_id !== false)
			{
				Db::exec(get_label('registration'), 'UPDATE tournament_regs SET ' . $column . ' = ? WHERE tournament_id = ? AND user_id = ?', $place, $tournament_id, $other_id);
			}
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET ' . $column . ' = ? WHERE tournament_id = ? AND user_id = ?', $place - 1, $tournament_id, $user_id);
			sync_seating_mapping($tournament_id);
			Db::commit();
			return;
		}

		// Build the current group (whole team or single player)
		$cur_members = array();
		if ($team_size > 1 && $team_id !== null)
		{
			$q = new DbQuery(
				'SELECT user_id, reg_order FROM tournament_regs WHERE tournament_id = ? AND team_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0 ORDER BY reg_order ASC',
				$tournament_id, $team_id, $flags_filter, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
			while ($r = $q->next()) { $cur_members[] = $r; }
		}
		else
		{
			$user_id = (int)get_required_param('user_id');
			list($my_order) = Db::record(get_label('registration'),
				'SELECT reg_order FROM tournament_regs WHERE tournament_id = ? AND user_id = ?',
				$tournament_id, $user_id);
			$cur_members[] = array($user_id, (int)$my_order);
		}
		if (empty($cur_members)) { return; }

		$my_min_order = (int)$cur_members[0][1];

		// Find the player just before this group
		$prev_row = (new DbQuery(
			'SELECT user_id, reg_order, team_id FROM tournament_regs WHERE tournament_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0 AND reg_order < ? ORDER BY reg_order DESC LIMIT 1',
			$tournament_id, $flags_filter, USER_TOURNAMENT_FLAG_NOT_ACCEPTED, $my_min_order
		))->next();
		if (!$prev_row) { return; }

		list($prev_user_id, $prev_order, $prev_team_id) = $prev_row;

		// Build the preceding group (whole team or single player)
		$prev_members = array();
		if ($team_size > 1 && $prev_team_id !== null)
		{
			$q = new DbQuery(
				'SELECT user_id, reg_order FROM tournament_regs WHERE tournament_id = ? AND team_id = ? AND (flags & ?) <> 0 AND (flags & ?) = 0 ORDER BY reg_order ASC',
				$tournament_id, $prev_team_id, $flags_filter, USER_TOURNAMENT_FLAG_NOT_ACCEPTED);
			while ($r = $q->next()) { $prev_members[] = $r; }
		}
		else
		{
			$prev_members[] = array($prev_user_id, $prev_order);
		}

		// Merge and sort all reg_orders, redistribute: current group gets the smallest N
		$all_orders = array_merge(array_column($cur_members, 1), array_column($prev_members, 1));
		sort($all_orders);
		$n = count($cur_members);

		Db::begin();
		foreach ($cur_members as $i => $mem)
		{
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET reg_order = ? WHERE tournament_id = ? AND user_id = ?', $all_orders[$i], $tournament_id, $mem[0]);
		}
		foreach ($prev_members as $i => $mem)
		{
			Db::exec(get_label('registration'), 'UPDATE tournament_regs SET reg_order = ? WHERE tournament_id = ? AND user_id = ?', $all_orders[$n + $i], $tournament_id, $mem[0]);
		}
		sync_seating_mapping($tournament_id);
		Db::commit();
	}

	function move_registration_up_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_TOURNAMENT_REFEREE, 'Move a registration one position up within its group. For team tournaments pass team_id to move the whole team.');
		$help->request_param('tournament_id', 'Tournament id.');
		$help->request_param('user_id', 'User id to move up (ignored when team_id is provided).', 'required unless team_id given');
		$help->request_param('team_id', 'Team id. If provided and tournament has team_size > 1, moves the whole team up.', 'null');
		$help->request_param('flags_filter', 'Permission flag to filter group (USER_PERM_PLAYER or USER_PERM_REFEREE etc).');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Tournament Operations', CURRENT_VERSION);

?>