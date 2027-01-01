<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/localization.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/club.php';

function send_activation_email($user_id, $name, $email)
{
	global $_lang;

	if (!empty($email))
	{
		$email_code = md5(rand_string(8));
		$tags = array(
			'root' => new Tag(get_server_url()),
			'user_name' => new Tag($name),
			// No address in the link: email_request.php takes it from the code (send_notification() writes it).
			'url' => new Tag(get_server_url() . '/email_request.php?user_id=' . $user_id . '&code=' . $email_code));
		
		list($subj, $body, $text_body) = include __DIR__ .  '/languages/' . get_lang_code($_lang) . '/email/user_activation.php';
		$body = parse_tags($body, $tags);
		$text_body = parse_tags($text_body, $tags);
		send_notification($email, $body, $text_body, $subj, $user_id, $_lang, EMAIL_OBJ_SIGN_IN, 0, $email_code);
	}
}

// A new random password for the account, sent to $email, its address - for whoever has forgotten theirs
// (password_reset in api/ops/account.php), and for whoever asks for their account and knows its email
// (account_claim_request() in include/account_claim.php).
function reset_password($user_id, $email)
{
	$password = rand_string(8);
	Db::begin();
	Db::exec(get_label('user'), 'UPDATE users SET password = ? WHERE id = ?', md5($password), $user_id);
	if (Db::affected_rows() > 0)
	{
		db_log(LOG_OBJECT_USER, 'reset password', NULL, $user_id);
	}
	Db::commit();

	$body = get_label('Your password at') . ' <a href="' . PRODUCT_URL . '">' . PRODUCT_NAME .'</a> ' . get_label('has been reset to') . ' <b>' . $password . '</b>';
	$text_body = get_label('Your password at') . ' ' . PRODUCT_URL . ' ' . get_label('has been reset to') . ' ' . $password . "\r\n\r\n";
	send_email($email, $body, $text_body, 'Mafia');
}

// $send_activation is false when the email is confirmed already - by Google, see oauth_create in api/ops/account.php.
function create_user($names, $email, $club_id, $city_id, $flags = NEW_USER_FLAGS, $send_activation = true)
{
	$name_id = $names->get_id();
	if ($name_id <= 0)
	{
		throw new Exc(get_label('Please enter [0].', get_label('user name')));
	}

	$email = trim($email);
	if (!empty($email) && !is_email($email))
	{
		throw new Exc(get_label('[0] is not a valid email address.', $email));
	}
	
	$langs = LANG_ALL;
	if ($club_id <= 0)
	{
		if ($city_id < 0)
		{
			throw new Exc(get_label('Please enter user city.'));
		}
		$query = new DbQuery('SELECT c.id, c.langs, i.country_id FROM clubs c JOIN cities i ON i.id = c.city_id JOIN cities ui ON ui.id = ? WHERE i.area_id = ui.area_id', $city_id);
		if ($row = $query->next())
		{
			list($cid, $clangs, $country_id) = $row;
			if (!$query->next())
			{
				$club_id = (int)$cid;
				$langs = (int)$clangs;
			}
		}
		else
		{
			list ($country_id) = Db::record(get_label('city'), 'SELECT country_id FROM cities WHERE id = ?', $city_id);
		}
		
		if ($club_id <= 0)
		{
			$club_id = NULL;
		}
	}
	else if ($city_id < 0)
	{
		list ($city_id, $langs, $country_id) = Db::record(get_label('club'), 
			'SELECT c.city_id, c.langs, i.country_id'.
			' FROM clubs c'.
			' JOIN cities i ON i.id = c.city_id'.
			' WHERE c.id = ?', $club_id);
	}
	else
	{
		list ($langs, $country_id) = Db::record(get_label('club'), 
			'SELECT c.langs, i.country_id'.
			' FROM clubs c'.
			' JOIN cities i ON i.id = c.city_id'.
			' WHERE c.id = ?', $club_id);
	}
	
	$lang = LANG_NO;
	if (isset($_SESSION['lang_code']))
	{
		$lang = get_lang_by_code($_SESSION['lang_code']);
	}
	
	if (!is_valid_lang($lang))
	{
		// Hardcoded country ids. Please make sure they always match the countries
		switch ($country_id)
		{
			case 2: // Russia
			case 3: // Belarus
				$lang = LANG_RUSSIAN;
				break;
			case 8: // Ukraine
				$lang = LANG_UKRAINIAN;
				break;
			default:
				$lang = LANG_ENGLISH;
				break;
		}
	}

	if (($langs & $lang) == 0)
	{
		$langs |= $lang;
	}
	
	Db::exec(
		get_label('user'), 
		'INSERT INTO users (name_id, password, auth_key, email, flags, club_id, languages, reg_time, def_lang, city_id) ' .
			'VALUES (?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, ?)',
		$name_id, md5(rand_string(8)), '', $email, $flags, $club_id, $langs, $lang, $city_id);
	list ($user_id) = Db::record(get_label('user'), 'SELECT LAST_INSERT_ID()');
	
	$name = $names->to_string();
	$log_details = new stdClass();
	$log_details->name = $name;
	$log_details->email = $email;
	$log_details->flags = $flags;
	$log_details->langs = $langs;
	$log_details->def_lang = $lang;
	$log_details->city_id = $city_id;
	db_log(LOG_OBJECT_USER, 'created', $log_details, $user_id);
	
	if ($club_id != NULL)
	{
		Db::exec(get_label('user'), 'INSERT INTO club_regs (user_id, club_id, flags) VALUES (?, ?, ' . USER_CLUB_NEW_PLAYER_FLAGS . ')', $user_id, $club_id);
		db_log(LOG_OBJECT_USER, 'joined club', NULL, $user_id, $club_id);
	}
	
	if ($send_activation)
	{
		send_activation_email($user_id, $name, $email);
	}
	return $user_id;
}

class UserPageBase extends PageBase
{
	protected $id;
	protected $name;
	protected $email;
	protected $flags;
	protected $icon;
	protected $games_moderated;
	protected $reg_date;
	protected $langs;
	protected $title;
	protected $city;
	protected $country;
	protected $city_id;
	protected $country_id;
	protected $club_id;
	protected $club;
	protected $club_flags;
	protected $club_icon;
	protected $mwt_id;
	protected $imafia_id;
	protected $emo_id;
	
	protected function prepare()
	{
		global $_lang;
	
		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('user')));
		}
		$this->id = $_REQUEST['id'];

		list ($this->name, $this->email, $this->flags, $this->icon, $this->games_moderated, $this->reg_date, $this->langs, $this->city, $this->country, $this->club_id, $this->club, $this->club_flags, $this->club_icon, $this->mwt_id, $this->imafia_id, $this->emo_id, $this->city_id, $this->country_id) = 
			Db::record(get_label('user'),
				'SELECT nu.name, u.email, u.flags, u.icon, u.games_moderated, u.reg_time, u.languages, ni.name, no.name, c.id, nc.name, c.flags, c.icon, u.mwt_id, u.imafia_id, u.emo_id, i.id, o.id FROM users u' .
					' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
					' JOIN cities i ON i.id = u.city_id' .
					' JOIN countries o ON o.id = i.country_id' .
					' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0' .
					' JOIN names no ON no.id = o.name_id AND (no.langs & '.$_lang.') <> 0' .
					' LEFT OUTER JOIN clubs c ON c.id = u.club_id' .
					' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
					' WHERE u.id = ?',
				$this->id);
		$this->title = $this->name;
	}

	protected function show_title()
	{
		global $_profile;

		// Someone else's player is compared with whoever looks at them, the viewer on the left; one's
		// own, or anybody's for a guest, waits for the second player to be chosen.
		$compare_url = 'player_compare.php?id1=' . $this->id;
		if ($_profile != NULL && $_profile->user_id != $this->id)
		{
			$compare_url = 'player_compare.php?id1=' . $_profile->user_id . '&id2=' . $this->id;
		}

		$menu = array
		(
			new MenuItem('user_info.php?id=' . $this->id, get_label('Player'), get_label('User information')),
			new MenuItem('user_clubs.php?id=' . $this->id, get_label('Clubs'), get_label('[0] clubs', $this->title)),
			new MenuItem('user_series.php?id=' . $this->id, get_label('Series'), get_label('[0] series history', $this->title)),
			new MenuItem('user_tournaments.php?id=' . $this->id, get_label('Tournaments'), get_label('[0] tournaments history', $this->title)),
			new MenuItem('user_events.php?id=' . $this->id, get_label('Events'), get_label('[0] events history', $this->title)),
			new MenuItem('user_games.php?id=' . $this->id, get_label('Games'), get_label('Games list of [0]', $this->title)),
			new MenuItem('#stats', get_label('Stats'), NULL, array
			(
				new MenuItem('user_stats.php?id=' . $this->id, get_label('General~stats'), get_label('General statistics. How many games played, winning percentage, nominating/voting, etc.')),
				new MenuItem('user_by_numbers.php?id=' . $this->id, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.')),
				new MenuItem($compare_url, get_label('Compare'), get_label('Compare [0] with other players', $this->title)),
				new MenuItem('user_referees.php?id=' . $this->id, get_label('Referees'), get_label('How [0] played with different referees', $this->title)),
			)),
			new MenuItem('#resources', get_label('Resources'), NULL, array
			(
				new MenuItem('user_photos.php?id=' . $this->id, get_label('Photos'), get_label('Photos of [0]', $this->title)),
				// Anybody's albums are seen by everybody: what the player has shown, not a setting of theirs.
				new MenuItem('user_albums.php?id=' . $this->id, get_label('Photo albums'), get_label('Photo albums of [0]', $this->title)),
				new MenuItem('user_videos.php?id=' . $this->id, get_label('Videos'), get_label('Videos with [0].', $this->title)),
				// new MenuItem('club_tasks.php?id=' . $this->id, get_label('Tasks'), get_label('Learning tasks and puzzles.')),
				// new MenuItem('club_articles.php?id=' . $this->id, get_label('Articles'), get_label('Books and articles.')),
				// new MenuItem('club_links.php?id=' . $this->id, get_label('Links'), get_label('Links to custom mafia web sites.')),
			))
		);
		// No menu "Management" on one's own page any more: the sounds and the music of the game are on the tab Game
		// of the settings (account_game.php), the albums among the resources above.

		$h = new EntityHeader($this->title, get_label('Ratings'), 'ratings.php');
		$h->round = true;

		$user_pic = new Picture(USER_PICTURE);
		$user_pic->set($this->id, $this->name, $this->flags, $this->icon);
		$h->art = card_art($user_pic, $this->name);
		// One's own account is set up on the page of the settings (account.php) - a button of its own, the only thing to
		// do there: as an icon it would be the one item of a menu "≡" (PageBase::manage_menu() folds the icons into it).
		// A manager of the player's club edits theirs in the dialog.
		if ($_profile != NULL && $_profile->user_id == $this->id)
		{
			$h->side = '<button class="eh-cta ghost" onclick="location.href=\'account.php\'">' . get_label('Settings') . '</button>';
		}
		else if (is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $this->id, $this->club_id))
		{
			$h->actions = '<button class="icon" onclick="mr.editUser(' . $this->id . ')" title="' . get_label('Account settings') . '">' . PageBase::icon('edit') . '</button>';
		}

		if (!is_null($this->mwt_id))
		{
			$h->sub .= '<a class="eh-ext" href="https://mafiaworldtour.com/user/' . $this->mwt_id . '/show" target="_blank"><img src="images/fiim.png" width="20" title="' . get_label('[0] link', 'MWT') . '"></a>';
		}
		if (!is_null($this->imafia_id))
		{
			$h->sub .= '<a class="eh-ext" href="https://imafia.org/u/' . $this->imafia_id . '" target="_blank"><img src="images/imafia.png" width="20" title="' . get_label('[0] link', 'iMafia') . '"></a>';
		}
		if (!is_null($this->emo_id))
		{
			$h->sub .= '<a class="eh-ext" href="https://tournament.emotion.games/players/' . $this->emo_id . '" target="_blank"><img src="images/emo.png" width="20" title="' . get_label('[0] link', 'Emotion.games') . '"></a>';
		}

		$h->fact('pin', place_links($this->city_id, $this->city, $this->country_id, $this->country));
		if ($this->club != NULL)
		{
			$this->club_pic->set($this->club_id, $this->club, $this->club_flags, $this->club_icon);
			$h->fact('users', PageBase::entity_link($this->club_pic, $this->club));
		}
		$h->fact('cal', get_label('Member since [0]', format_date($this->reg_date, get_timezone())));

		// The place in the ratings, counted the way the ratings page orders them - see user_info.php.
		list ($rating, $games, $won) = Db::record(get_label('user'), 'SELECT rating, games, games_won FROM users WHERE id = ?', $this->id);
		if ($games > 0)
		{
			list ($pos) = Db::record(get_label('rating'),
				'SELECT count(*) FROM users WHERE games > 0 AND (rating > ? OR (rating = ? AND (games < ? OR (games = ? AND (games_won > ? OR (games_won = ? AND id < ?))))))',
				$rating, $rating, $games, $games, $won, $won, $this->id);
			// The rating is kept less the 1000 everybody starts with, as everywhere: shown with it.
			// Before the button of the settings of one's own page, if there is one.
			$h->side = '<a class="bignum" href="ratings.php?bck=1&page=-' . $this->id . '"><b>#' . ($pos + 1) . '</b><span>' . get_label('Rating') . ' <strong>' . number_format(USER_INITIAL_RATING + $rating) . '</strong></span></a>' . $h->side;
		}

		$this->show_entity_header($h, $menu);
	}
}

function show_user_input($name, $value, $condition, $title, $js_function = 'mr.gotoFind')
{
	global $_profile;
	
	$clear_function_name = str_replace('-', '_', $name) . '_clear';

	echo '<input type="text" id="' . $name . '" placeholder="' . get_label('Select player') . '" title="' . $title . '"/>';
	echo '<button class="small_icon" onclick="' . $clear_function_name . '()">' . PageBase::icon('close') . '</button>';
	$url = 'api/control/user.php?control=' . $name;
	if (!empty($condition))
	{
		$url .= '&' . $condition;
	}
	$url .= '&term=';
?>
		<script>
		$("#<?php echo $name; ?>").autocomplete(
		{ 
			source: function(request, response)
			{
				$.getJSON("<?php echo $url; ?>" + $("#<?php echo $name; ?>").val(), null, response);
			}
			, select: function(event, ui) { <?php echo $js_function; ?>(ui.item); }
			, minLength: 0
		})
		.on("focus", function () { $(this).autocomplete("search", ''); })
		.val("<?php echo $value; ?>");
		
		function <?php echo $clear_function_name; ?>()
		{
			$("#<?php echo $name; ?>").val('');
			<?php echo $js_function; ?>({id:0});
		}
		</script>
<?php
}

?>