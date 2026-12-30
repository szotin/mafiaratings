<?php

require_once __DIR__ . '/picture.php';
require_once __DIR__ . '/localization.php';

// Pieces of the markup of the v3 design shared by the main page and the lists: the cards of
// tournaments and series, the tiles of clubs and leagues, small date stamps and the like.
// Everything here returns a string; nothing prints.

// The city of a card (.pc-meta, .meta) with its pin: a link to the page of the city (place_main.php)
// when its id is known, the bare name otherwise.
function card_city($city, $city_id)
{
	if (is_null($city_id))
	{
		return '<span>' . PageBase::icon('pin') . $city . '</span>';
	}
	return '<a href="place_main.php?bck=1&city=' . (int)$city_id . '">' . PageBase::icon('pin') . $city . '</a>';
}

// Two letters standing in for a missing picture: "GG" for Golden Gate, "Cr" for Craig.
function card_initials($name, $upper = true)
{
	$name = trim(html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8'));
	$words = preg_split('/[\s\-_.]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
	if (count($words) >= 2)
	{
		$result = mb_substr($words[0], 0, 1, 'UTF-8') . mb_substr($words[1], 0, 1, 'UTF-8');
	}
	else
	{
		$result = mb_substr($name, 0, 2, 'UTF-8');
	}
	$result = $upper ? mb_strtoupper($result, 'UTF-8') : mb_convert_case($result, MB_CASE_TITLE, 'UTF-8');
	return htmlspecialchars($result, ENT_QUOTES, 'UTF-8');
}

// The round picture of a player, or their initials on a colour of their own. $pic is a
// Picture(USER_PICTURE) to reuse; $icon is the player's icon column - the slot of the picture they
// wear, NULL for a player with none. The flags of a player say nothing about their picture, so
// they are not asked for.
// $size: 'sm' for the small one of a list, '' for the one of a table.
function card_avatar($pic, $id, $name, $icon, $size = 'sm')
{
	$pic->set($id, $name, 0, $icon);
	return card_avatar_of($pic, $id, $name, $size);
}

// The same for a picture set already - one that falls back from a photo of a tournament to one of
// a club to the player's own, say.
function card_avatar_of($pic, $id, $name, $size = 'sm')
{
	$cls = 'av' . ($size == '' ? '' : ' ' . $size);
	// The code is what the dialog that changes the picture finds it by - see Picture::code(). It is
	// on the initials too: there is no image to repoint when the player has no picture at all, so
	// the dialog puts one inside them.
	$code = $pic->code();
	if ($pic->has_image())
	{
		return '<span class="' . $cls . '"><img code="' . $code . '" src="' . $pic->url(ICONS_DIR) . '" alt="" loading="lazy" decoding="async"></span>';
	}
	return '<span class="' . $cls . ' t' . (($id % 6) + 1) . '" code="' . $code . '" aria-hidden="true">' . card_initials($name, false) . '</span>';
}

// What the one who runs the members of a club, or the users of the site, needs to know of an account
// in its row: nobody has ever signed in to it (the password is not set), and it gets no daily email
// of the notifications - turned off, or no address to send it to. Small marks before the city, for
// the members of a club (club_regs.php) and the users of the site (users.php). Empty for an account
// that has neither.
function card_account_marks($flags, $email)
{
	$result = '';
	if ($flags & USER_FLAG_NO_PASSWORD)
	{
		$result .= '<span class="acc-mark" title="' . get_label('Nobody has ever signed in to this account. Its password is not set.') . '">' . get_label('not activated') . '</span>';
	}
	if (trim((string)$email) === '')
	{
		$result .= '<span class="acc-mark off" title="' . get_label('The account has no email. It gets no daily email of the notifications.') . '">' . get_label('no email') . '</span>';
	}
	else if (($flags & USER_FLAG_NOTIFY) == 0)
	{
		$result .= '<span class="acc-mark off" title="' . get_label('The daily email of the notifications is turned off.') . '">' . get_label('unsubscribed') . '</span>';
	}
	return $result;
}

// A club in a row of a table: its small logo and its name. $icon is the club's icon column - the
// slot of its logo, NULL for a club with none. The closed sign is not drawn in a row, so the flags
// of the club are not asked for.
function card_club($pic, $id, $name, $icon)
{
	if ($id == NULL)
	{
		return '';
	}
	$pic->set($id, $name, 0, $icon);
	$logo = $pic->has_image() ?
		'<img code="' . $pic->code() . '" src="' . $pic->url(ICONS_DIR) . '" alt="" loading="lazy" decoding="async">' :
		'<span class="club-ini" code="' . $pic->code() . '" aria-hidden="true">' . card_initials($name) . '</span>';
	return '<a class="club" href="club_main.php?bck=1&id=' . $id . '" title="' . strip_tags($name) . '">' . $logo . '<span>' . $name . '</span></a>';
}

// The picture of a club, a league, a series in a tile: its own logo, or its initials. $pic is set
// already.
function card_logo($pic, $name)
{
	if ($pic->has_image())
	{
		return '<img class="logo" src="' . $pic->url(ICONS_DIR) . '" alt="" loading="lazy" decoding="async">';
	}
	return '<span class="logo is-empty" aria-hidden="true">' . card_initials($name) . '</span>';
}

// The short name of a month: "Nov", "Ноя".
function card_month_abbr($month)
{
	global $_lang;
	return mb_substr(get_month_name($month, $_lang, true), 0, 3, 'UTF-8');
}

// A date as a little calendar page: the month over the day.
function card_dstamp($time, $timezone)
{
	date_default_timezone_set($timezone);
	return '<span class="dstamp" aria-hidden="true"><span class="m">' . mb_strtoupper(card_month_abbr(date('n', $time)), 'UTF-8') . '</span><span class="d">' . date('j', $time) . '</span></span>';
}

// The days of a tournament, short: "Nov 7–8", "7–8 ноя", "Oct 30 – Nov 2". Another year than the
// current one is added at the end.
function card_short_period($start, $duration, $timezone)
{
	global $_lang;

	date_default_timezone_set($timezone);
	$end = $start + max($duration, 1) - 1;
	$sd = date('j', $start);
	$ed = date('j', $end);
	$sm = card_month_abbr(date('n', $start));
	$em = card_month_abbr(date('n', $end));
	$same_month = date('Y-n', $start) == date('Y-n', $end);
	$same_day = $same_month && $sd == $ed;
	$year = date('Y', $end) != date('Y') ? ' ' . date('Y', $end) : '';
	if ($_lang == LANG_RUSSIAN || $_lang == LANG_UKRAINIAN)
	{
		$sm = mb_strtolower($sm, 'UTF-8');
		$em = mb_strtolower($em, 'UTF-8');
		if ($same_day)
		{
			return $sd . ' ' . $sm . $year;
		}
		if ($same_month)
		{
			return $sd . '–' . $ed . ' ' . $sm . $year;
		}
		return $sd . ' ' . $sm . ' – ' . $ed . ' ' . $em . $year;
	}
	if ($same_day)
	{
		return $sm . ' ' . $sd . $year;
	}
	if ($same_month)
	{
		return $sm . ' ' . $sd . '–' . $ed . $year;
	}
	return $sm . ' ' . $sd . ' – ' . $em . ' ' . $ed . $year;
}

// The picture of an entity on the band of its page. An entity with nothing to show - no picture of
// its own and none to fall back to - wears the initials of its name on a colour of its own, as it
// does in a list. The drawing that stands for its kind is not used there: it is a small thing in a
// large frame and reads as a mistake rather than as an empty place. The code is what the dialog
// that changes the picture finds it by - see Picture::code().
function card_art($pic, $name)
{
	return card_picture($pic, $name, TNAILS_DIR);
}

// The picture of an entity and the initials it wears when it has none, both in the markup with one
// of them turned off, so that the dialog that changes the picture can turn the place over without
// knowing how to build either of them - see showIcon() in form/icon.php. The picture is still drawn
// by Picture::show(), because the closed and canceled signs are drawn with it and they stay on
// whichever half is up. Which size of the picture the place shows is written on the markup: the
// dialog answers with a url for each size and has to pick the one this place has room for.
function card_picture($pic, $name, $dir, $own_only = false)
{
	$own = $pic->has_image($own_only);
	// Whether the place follows the whole chain or the picture of the object alone is written on the
	// markup too: the dialog answers both, and the button that changes a picture must not show the
	// one it cannot change - a tournament with no logo of its own was wearing the logo of its club
	// there, while its band, which goes by its own picture, wore its initials.
	$fallback = $own_only ? '' : ' data-fallback="1"';
	$attributes = 'class="art-pic' . ($own ? '' : ' pic-off') . '"' . ($dir == TNAILS_DIR ? ' data-tnail="1"' : '') . $fallback;
	ob_start();
	$pic->show($dir, false, 0, 0, $attributes);
	$img = ob_get_clean();
	// Picture::show() wraps the picture in a span of its own, for the closed and canceled signs that
	// go over it. When the picture is off and no sign is drawn, that span is empty, and an empty span
	// is still an element: where the halves stand one under the other it takes a gap of its own. So
	// it goes off together with the picture. A sign with no picture under it keeps the span up, and
	// the sign is drawn over the initials instead.
	$open = '<span style="position:relative;">';
	if (!$own && substr_count($img, '<img') < 2 && strncmp($img, $open, strlen($open)) == 0)
	{
		$img = '<span class="pic-off" style="position:relative;">' . substr($img, strlen($open));
	}
	return $img . '<span class="art-ini t' . ((((int)$pic->object_id()) % 6) + 1) . ($own ? ' pic-off' : '') .
		'" code="' . $pic->code() . '" title="' . $pic->title() . '"' . $fallback . ' aria-hidden="true">' . card_initials($name) . '</span>';
}

// The picture of a thing that is not made yet - the logo row of a creation form and the logo of the
// summary beside it. There is nothing to show: no object, so no picture and no colour of its own,
// and the name is still being typed. So the frame stands empty, in the grey of the colours a card
// uses, and takes the initials of the name as it is written - see detailsLogo() in
// include/details_tab.php; the picture waits beside them, turned off until one is chosen. The
// drawing that stands for the kind is not used here either, for the reason card_art() gives.
// $id is the name of the place: the two halves are $id-img and $id-ini.
function card_new_picture($id)
{
	return '<img id="' . $id . '-img" class="pic-off" alt="">' .
		'<span id="' . $id . '-ini" class="art-ini t5" aria-hidden="true"></span>';
}

// The picture of a tournament filling a card: its logo over a blurred copy of itself; or, when it
// has none, its initials with the logo of the club in the corner. Both pictures are set already.
// $pic is the picture of whatever the cover is of - a tournament, an event, a club, an album -
// and $club_pic the logo that goes in the corner of the initials, or NULL for no logo there.
//
// $own_only: whether the cover is drawn from the picture of the object alone. A tournament wears
// its own picture or its initials and nothing else, while the cover of a photo album falls back
// down the chain like the rest of the site - to the picture of the game day, the tournament, the
// club it is from. The markup says which, because the dialog that changes the picture has to
// answer the same question when it turns the cover over.
//
// Both halves are always in the markup and one of them is turned off, so that the dialog that
// changes the picture can turn the cover over without knowing how to build it: giving an object
// its first picture or taking its last one away changes the shape of the cover, not just an url.
// The blurred copy carries the code and the other two are found beside it - see showIcon() in
// form/icon.php, and Picture::code() for what the code is.
function card_cover($pic, $club_pic, $name, $own_only = true)
{
	$own = $own_only ? $pic->has_image(true) : $pic->has_image();
	$off = $own ? '' : ' pic-off';
	$url = $own ? $pic->url(TNAILS_DIR) : '';
	$html = '<span class="cv-blur' . $off . '" code="' . $pic->code() . '"' . ($own_only ? '' : ' data-fallback="1"') .
		($own ? ' style="background-image: url(\'' . $url . '\');"' : '') . '></span>';
	$html .= '<img class="cv-logo' . $off . '"' . ($own ? ' src="' . $url . '"' : '') . ' alt="" loading="lazy" decoding="async">';
	$html .= '<span class="pc-fallback' . ($own ? ' pic-off' : '') . '"><span class="pc-mono">' . card_initials($name) . '</span>';
	if (!is_null($club_pic) && $club_pic->has_image())
	{
		$html .= '<img class="pc-club" src="' . $club_pic->url(ICONS_DIR) . '" alt="">';
	}
	return $html . '</span>';
}

// The two choices of a list - past and future, say - as a segmented switch. $items is an array of
// array(url, text, is_current).
function card_seg($items, $label)
{
	$html = '<nav class="seg" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">';
	foreach ($items as $item)
	{
		list($url, $text, $current) = $item;
		$html .= '<a href="' . $url . '"' . ($current ? ' aria-current="page"' : '') . '>' . $text . '</a>';
	}
	return $html . '</nav>';
}

// The actions of a row of a table as one button, "≡", that opens a menu of them - rather than a
// row of icons nobody can tell apart. $items is an array of array(onclick, image, words); the
// image is one of images/*.png the buttons used to show, drawn as the line icon standing for it
// (PageBase::image_icon()). site.js closes the menu on a click
// anywhere else and on Escape. A single action is its own icon button instead.
function card_row_menu($items, $label = NULL)
{
	if (count($items) == 0)
	{
		return '';
	}
	if (count($items) == 1)
	{
		// A menu of one item is a click for nothing: the item is a button of its own, its words the title.
		list($onclick, $image, $words) = $items[0];
		$icon = PageBase::image_icon($image);
		return '<button type="button" class="icon" onclick="' . htmlspecialchars($onclick, ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars(strip_tags($words), ENT_QUOTES, 'UTF-8') . '">' . ((strpos($icon, '/') === false) ? PageBase::icon($icon) : '<img src="' . $icon . '" alt="">') . '</button>';
	}
	if (is_null($label))
	{
		$label = get_label('Actions');
	}
	$html = '<details class="row-menu"><summary title="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">' . PageBase::icon('menu') . '</summary><div class="rm-list" role="menu">';
	// Drawn as the menu of an entity is (PageBase::manage_menu()), in the line icons of the site and
	// in the same order - deleting last, in red -, but with a line before deleting only: the menu of
	// a row is a few entries, and a line between each two of them would be most of it.
	$groups = array();
	foreach ($items as $item)
	{
		list($onclick, $image, $words) = $item;
		$icon = PageBase::image_icon($image);
		$groups[PageBase::menu_button_group($icon)][] = PageBase::menu_button(htmlspecialchars($onclick, ENT_QUOTES, 'UTF-8'), $icon, $words);
	}
	ksort($groups);
	$merged = array();
	foreach ($groups as $group => $entries)
	{
		$key = ($group == PageBase::MENU_DANGER) ? PageBase::MENU_DANGER : PageBase::MENU_PLAY;
		$merged[$key] = isset($merged[$key]) ? array_merge($merged[$key], $entries) : $entries;
	}
	$html .= PageBase::menu_groups($merged);
	return $html . '</div></details>';
}

// The menu "≡" of a card or a tile in a list: what can be done with the thing, as its heading has it
// on its own page, in the same order (see PageBase::manage_menu()). $buttons are icon buttons, the
// thing's own and whatever the list adds of
// its own (removing a club from a league); $prep a MenuItem or NULL; $items what is under
// "Management" on its page (the *_manage_items() functions). Empty when there is nothing.
function card_menu($buttons, $prep = NULL, $items = array())
{
	if (is_null($prep) && count($items) == 0 && strpos($buttons, '<button') === false)
	{
		return '';
	}
	// Not the menu of a heading (eh-menu): one of a card is placed against the window when it opens,
	// as the menus of rows are, or the cover it stands on would cut it off - see site.js.
	$menu = str_replace('row-menu eh-menu', 'row-menu', trim(PageBase::manage_menu($buttons, $items, $prep)));
	return $menu == '' ? '' : '<div class="card-menu">' . $menu . '</div>';
}

// The filter by name of a list, asked of the database (a list is a page out of many): the words
// searched for, from ?search=, and the condition on a name_id column - "t.name_id", "s.name_id" -
// added to $condition. The names of a thing are rows of the table names, one for each language,
// sharing an id; any of them matches.
function card_search_condition($condition, $name_id_column)
{
	$search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
	if ($search != '')
	{
		$like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $search) . '%';
		$condition->add(' AND ' . $name_id_column . ' IN (SELECT n.id FROM names n WHERE n.name LIKE ?)', $like);
	}
	return $search;
}

// Its field, first on the first line of the toolbar of a list (see the toolbar pattern in
// site.css). Its id is not "search": that is the search of the site in the header.
function card_search_field($search, $placeholder = NULL)
{
	if (is_null($placeholder))
	{
		$placeholder = get_label('Filter by name');
	}
	$html = '<div class="field grow">' . PageBase::icon('search');
	$html .= '<input type="text" id="list-search" value="' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '" onkeydown="if (event.key == \'Enter\') listSearch()">';
	$html .= '<button class="small_icon" onclick="$(\'#list-search\').val(\'\'); listSearch()" title="' . get_label('Clear') . '">' . PageBase::icon('close') . '</button>';
	$html .= '</div>';
	$html .= '<script>function listSearch() { var s = $.trim($("#list-search").val()); goTo({search: (s == "" ? undefined : s), page: undefined}); }</script>';
	return $html;
}

// The address of the current page with some of its parameters changed: NULL removes one.
function card_url($changes)
{
	$params = $_GET;
	foreach ($changes as $key => $value)
	{
		if (is_null($value))
		{
			unset($params[$key]);
		}
		else
		{
			$params[$key] = $value;
		}
	}
	$query = http_build_query($params);
	return basename($_SERVER['SCRIPT_NAME']) . ($query == '' ? '' : '?' . $query);
}

// The options of the select "who played at least that many games" on the pages of nominations. A
// round scale instead of every tenth number: a club with 30000 games would get 1500 options. The
// scale stops at the half of the games; the current value is kept even when it is not on it.
function card_min_games_options($min_games, $games_count)
{
	$min_games = (int)$min_games;
	$values = array();
	foreach (array(0, 10, 20, 50, 100, 200, 300, 500, 1000, 1500, 2000, 3000, 5000, 10000) as $i)
	{
		if ($i <= $games_count / 2)
		{
			$values[] = $i;
		}
	}
	if (!in_array($min_games, $values))
	{
		$values[] = $min_games;
		sort($values);
	}
	$html = '';
	foreach ($values as $i)
	{
		$html .= '<option value="' . $i . '"' . ($i == $min_games ? ' selected' : '') . '>' . ($i == 0 ? get_label('All players') : get_label('[0] or more games', $i)) . '</option>';
	}
	return $html;
}

?>
