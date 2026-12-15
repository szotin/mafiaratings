<?php

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/picture.php';
require_once __DIR__ . '/image.php';
require_once __DIR__ . '/series.php';

// The pictures of an object: the set of up to ICON_COUNT of them that lives in the object's
// directory under pics/, and which of them is the current one. include/picture.php explains the
// model; everything that shows or changes the set - the dialog form/icon.php and the
// api/ops/icon.php it posts to - comes through here, because the set works the same way for every
// kind of object that has a picture.
//
// Four things differ between the kinds, and that is all an IconTarget holds: the directory the set
// lives in and whose it is, the row the current slot is kept in, who may change it, and the
// picture as the page draws it - fallback chain and all, so the dialog can show what the object
// would wear with no picture of its own. The kind is named by the letter the pictures of that kind
// already carry on the page - their PIC_CODE - so the dialog that changes them has nothing of its
// own to translate.
//
// A player's custom photo for a club, an event or a tournament is not a set of its own: the set is
// the player's, and the registration row only points into it. So for those three kinds the target
// is the player's directory and the player's id, with the registration row to write. Which is
// also why giving a player a photo in a competition is picking one of the player's own pictures,
// and why deleting one has to clear every row that pointed at it.
class IconTarget
{
	public $dir;          // the directory of the set, reached from where the caller runs
	public $id;           // whose set it is
	public $icon;         // the slot that is current now, or NULL for none
	public $of_a_user;    // the set belongs to a player, so the registrations point into it too
	public $table;        // the table the current slot is kept in
	public $key;          // column => value of the row of it
	public $title;        // what the dialog that changes the set is called
	public $none_title;   // what wearing none of the set is called there
	public $shared_slots;  // slots something other than the row this dialog changes is showing
	public $locked_slots;  // slots the caller may not take out of the set at all
	public $code;         // what the pictures of it are marked with on the page
	public $pic;          // the picture as the page draws it, fallback chain and all
	public $clear_flags;  // bits of the row that changing the picture by hand makes untrue
	public $log_object;
	public $log_id;
	public $log_club_id;

	private $name;
	private $flags;
	private $secondary_id;

	// Remembers the picture and what it takes to draw it with another slot of the set.
	public function picture($pic, $name, $flags, $secondary_id = NULL)
	{
		$this->pic = $pic;
		$this->name = $name;
		$this->flags = (int)$flags;
		$this->secondary_id = $secondary_id;
		$this->with($this->icon);
		$this->code = $pic->code();
	}

	// The picture as it would be with the given slot of the set on - NULL for none of them, which
	// is what the rest of the chain is there for.
	public function with($icon)
	{
		$this->pic->set($this->id, $this->name, $this->flags, $icon, $this->secondary_id);
		return $this->pic;
	}

	// Makes the picked slot the current one of the row.
	public function write($icon)
	{
		global $_profile;

		$conditions = array();
		foreach ($this->key as $column => $value)
		{
			$conditions[] = $column . ' = ?';
		}
		$sql = 'UPDATE ' . $this->table . ' SET icon = ?' .
			(is_null($this->clear_flags) ? '' : ', flags = flags & ~' . $this->clear_flags) .
			' WHERE ' . implode(' AND ', $conditions);
		$args = array_merge(array($this->log_object, $sql, $icon), array_values($this->key));
		call_user_func_array('Db::exec', $args);

		// The header draws the picture of whoever is signed in out of the profile kept in their
		// session, and a profile is read from the database again only when what it holds has changed
		// (see Profile::VERSION). So a player who puts a picture on would go on seeing no picture of
		// themselves up there until they signed in anew - and used to see the drawing of a man in a
		// hat that stood in for one. The profile is told here instead.
		if ($this->table == 'users' && !is_null($_profile) && isset($this->key['id']) && $this->key['id'] == $_profile->user_id)
		{
			$_profile->user_icon = $icon;
		}
	}

	// Works out who is showing which slot of the set, and what that lets the caller do with it.
	//
	// A set belongs to whoever the pictures are of, but a competition that picked one of them is
	// counting on it: the players of a tournament wear the pictures the tournament chose, and
	// taking one away from under it breaks the look its manager built. So a picture may be deleted
	// only by someone who may change every place it is showing - the player's account, and each
	// club, event and tournament that points at it. A picture nothing points at is anybody's to
	// delete, which is how a manager takes back an upload of their own; and the player's account
	// picture is the player's to delete as long as no competition has pinned it.
	//
	// $shared_slots are the slots something other than the row this dialog changes is showing: the
	// dialog asks a sterner question before deleting one of them, because other pages will change.
	// $locked_slots are the ones the caller may not delete at all - the dialog gives them no cross
	// and api/ops/icon.php refuses them, so the rule holds whoever is asking.
	public function note_who_shows_what()
	{
		$shared = array();
		$locked = array();

		list ($icon, $home_club_id) = Db::record(get_label('user'), 'SELECT icon, club_id FROM users WHERE id = ?', $this->id);
		if (!is_null($icon))
		{
			$this->note_place($shared, $locked, $icon, $this->table == 'users',
				is_permitted(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $this->id, $home_club_id));
		}

		$query = new DbQuery('SELECT icon, club_id FROM club_regs WHERE user_id = ? AND icon IS NOT NULL', $this->id);
		while ($row = $query->next())
		{
			list ($icon, $club_id) = $row;
			$this->note_place($shared, $locked, $icon,
				$this->table == 'club_regs' && $this->key['club_id'] == $club_id,
				is_permitted(PERMISSION_CLUB_MANAGER, $club_id));
		}

		$query = new DbQuery(
			'SELECT r.icon, r.event_id, e.club_id, e.tournament_id FROM event_regs r' .
			' JOIN events e ON e.id = r.event_id' .
			' WHERE r.user_id = ? AND r.icon IS NOT NULL', $this->id);
		while ($row = $query->next())
		{
			list ($icon, $event_id, $club_id, $tournament_id) = $row;
			$this->note_place($shared, $locked, $icon,
				$this->table == 'event_regs' && $this->key['event_id'] == $event_id,
				is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $event_id, $tournament_id));
		}

		$query = new DbQuery(
			'SELECT r.icon, r.tournament_id, t.club_id FROM tournament_regs r' .
			' JOIN tournaments t ON t.id = r.tournament_id' .
			' WHERE r.user_id = ? AND r.icon IS NOT NULL', $this->id);
		while ($row = $query->next())
		{
			list ($icon, $tournament_id, $club_id) = $row;
			$this->note_place($shared, $locked, $icon,
				$this->table == 'tournament_regs' && $this->key['tournament_id'] == $tournament_id,
				is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $tournament_id));
		}

		$this->shared_slots = array_keys($shared);
		$this->locked_slots = array_keys($locked);
	}

	// One place that is showing a slot: it makes the slot shared unless it is the very row this
	// dialog changes, and locks it unless the caller may change that place.
	private function note_place(&$shared, &$locked, $icon, $is_own_row, $permitted)
	{
		$slot = (int)$icon;
		if (!$is_own_row)
		{
			$shared[$slot] = true;
		}
		if (!$permitted)
		{
			$locked[$slot] = true;
		}
	}

	// Forgets the slots whose pictures are gone. Everything that could point at them is cleared:
	// for the set of a player that is the player and every competition they have a photo in, for
	// any other set just the object itself.
	public function forget($slots)
	{
		if (count($slots) <= 0)
		{
			return;
		}
		$list = implode(', ', $slots);
		if ($this->of_a_user)
		{
			Db::exec(get_label('user'), 'UPDATE users SET icon = NULL WHERE id = ? AND icon IN (' . $list . ')', $this->id);
			Db::exec(get_label('user'), 'UPDATE club_regs SET icon = NULL WHERE user_id = ? AND icon IN (' . $list . ')', $this->id);
			Db::exec(get_label('user'), 'UPDATE event_regs SET icon = NULL WHERE user_id = ? AND icon IN (' . $list . ')', $this->id);
			Db::exec(get_label('user'), 'UPDATE tournament_regs SET icon = NULL WHERE user_id = ? AND icon IN (' . $list . ')', $this->id);
			return;
		}
		$conditions = array();
		foreach ($this->key as $column => $value)
		{
			$conditions[] = $column . ' = ?';
		}
		$sql = 'UPDATE ' . $this->table . ' SET icon = NULL WHERE ' . implode(' AND ', $conditions) . ' AND icon IN (' . $list . ')';
		$args = array_merge(array($this->log_object, $sql), array_values($this->key));
		call_user_func_array('Db::exec', $args);
	}
}

// Reads the object the request is about, checks that the caller may change its pictures, and
// answers what is needed to show and to change them. $root is what pics/ is reached through from
// where the caller runs.
function get_icon_target($type, $id, $secondary_id, $root)
{
	global $_lang;

	$target = new IconTarget();
	$target->id = $id;
	$target->of_a_user = false;
	$target->clear_flags = NULL;
	$target->log_id = $id;
	$target->log_club_id = NULL;
	// Wearing none of the set means something different for a photo of a player in a competition
	// than for everything else: there it is not having no picture but following the player's own,
	// which is what the chain falls back to.
	$target->none_title = get_label('No picture');
	// Only a set that belongs to a player is reached through more than one row - see
	// IconTarget::note_what_others_show(). Any other set has the object's own row and no more.
	$target->shared_slots = array();
	$target->locked_slots = array();

	switch ($type)
	{
		case CLUB_PIC_CODE:
			check_permissions(PERMISSION_CLUB_MANAGER, $id);
			list ($name, $flags, $target->icon) = Db::record(get_label('club'),
				'SELECT n.name, c.flags, c.icon FROM clubs c' .
				' JOIN names n ON n.id = c.name_id AND (n.langs & ' . $_lang . ') <> 0' .
				' WHERE c.id = ?', $id);
			$target->dir = $root . CLUB_PICS_DIR;
			$target->table = 'clubs';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_CLUB;
			$target->log_club_id = $id;
			$target->title = get_label('Pictures of [0]', $name);
			$target->picture(new Picture(CLUB_PICTURE), $name, $flags);
			break;

		case LEAGUE_PIC_CODE:
			check_permissions(PERMISSION_LEAGUE_MANAGER, $id);
			list ($name, $flags, $target->icon) = Db::record(get_label('league'),
				'SELECT n.name, l.flags, l.icon FROM leagues l' .
				' JOIN names n ON n.id = l.name_id AND (n.langs & ' . $_lang . ') <> 0' .
				' WHERE l.id = ?', $id);
			$target->dir = $root . LEAGUE_PICS_DIR;
			$target->table = 'leagues';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_LEAGUE;
			$target->title = get_label('Pictures of [0]', $name);
			$target->picture(new Picture(LEAGUE_PICTURE), $name, $flags);
			break;

		case TOURNAMENT_PIC_CODE:
			list ($name, $flags, $target->icon, $club_id, $club_name, $club_flags, $club_icon) = Db::record(get_label('tournament'),
				'SELECT nt.name, t.flags, t.icon, t.club_id, nc.name, c.flags, c.icon FROM tournaments t' .
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
				' JOIN clubs c ON c.id = t.club_id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
				' WHERE t.id = ?', $id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $id);
			$target->dir = $root . TOURNAMENT_PICS_DIR;
			$target->table = 'tournaments';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_TOURNAMENT;
			$target->log_club_id = $club_id;
			$target->title = get_label('Pictures of [0]', $name);
			$pic = new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE));
			$pic->set($id, $name, $flags, $target->icon)->set($club_id, $club_name, $club_flags, $club_icon);
			$target->picture($pic, $name, $flags);
			break;

		case SERIES_PIC_CODE:
			list ($name, $flags, $target->icon, $league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon) =
				Db::record(get_label('series~accusative'),
					'SELECT ns.name, s.flags, s.icon, ' . series_owner_fields() . ' FROM series s' .
					' JOIN names ns ON ns.id = s.name_id AND (ns.langs & ' . $_lang . ') <> 0' .
					series_owner_join() .
					' WHERE s.id = ?', $id);
			$owner = SeriesOwner::from_row($league_id, $league_name, $league_flags, $league_icon, $club_id, $club_name, $club_flags, $club_icon);
			check_series_permissions($owner, $id);
			$target->dir = $root . SERIES_PICS_DIR;
			$target->table = 'series';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_SERIES;
			$target->log_club_id = $owner->club_id;
			$target->title = get_label('Pictures of [0]', $name);
			$pics = new SeriesPicture();
			$target->picture($pics->set($id, $name, $flags, $target->icon, $owner), $name, $flags);
			break;

		case EVENT_PIC_CODE:
			list ($name, $flags, $target->icon, $club_id, $club_name, $club_flags, $club_icon,
					$tournament_id, $tournament_name, $tournament_flags, $tournament_icon) =
				Db::record(get_label('event'),
					'SELECT ne.name, e.flags, e.icon, e.club_id, nc.name, c.flags, c.icon, e.tournament_id, nt.name, t.flags, t.icon FROM events e' .
					' JOIN names ne ON ne.id = e.name_id AND (ne.langs & ' . $_lang . ') <> 0' .
					' JOIN clubs c ON c.id = e.club_id' .
					' JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
					' LEFT OUTER JOIN tournaments t ON t.id = e.tournament_id' .
					' LEFT OUTER JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
					' WHERE e.id = ?', $id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $id, $tournament_id);
			$target->dir = $root . EVENT_PICS_DIR;
			$target->table = 'events';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_EVENT;
			$target->log_club_id = $club_id;
			$target->title = get_label('Pictures of [0]', $name);
			$pic = new Picture(EVENT_PICTURE, new Picture(TOURNAMENT_PICTURE, new Picture(CLUB_PICTURE)));
			$pic->set($id, $name, $flags, $target->icon)->
				set($tournament_id, $tournament_name, $tournament_flags, $tournament_icon)->
				set($club_id, $club_name, $club_flags, $club_icon);
			$target->picture($pic, $name, $flags);
			break;

		case ADDRESS_PIC_CODE:
			list ($name, $flags, $target->icon, $club_id) = Db::record(get_label('address'),
				'SELECT n.name, a.flags, a.icon, a.club_id FROM addresses a' .
				' JOIN names n ON n.id = a.name_id AND (n.langs & ' . $_lang . ') <> 0' .
				' WHERE a.id = ?', $id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
			$target->dir = $root . ADDRESS_PICS_DIR;
			$target->table = 'addresses';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_ADDRESS;
			$target->log_club_id = $club_id;
			// A picture chosen by hand is not the map of the address that get_address_coordinates()
			// draws and throws away - see include/address.php.
			$target->clear_flags = ADDRESS_FLAG_GENERATED;
			$target->title = get_label('Pictures of [0]', $name);
			$target->picture(new Picture(ADDRESS_PICTURE), $name, $flags);
			break;

		case ALBUM_PIC_CODE:
			list ($name, $target->icon, $club_id, $user_id) = Db::record(get_label('photo album'),
				'SELECT name, icon, club_id, user_id FROM photo_albums WHERE id = ?', $id);
			check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $user_id, $club_id);
			$target->dir = $root . ALBUM_PICS_DIR;
			$target->table = 'photo_albums';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_PHOTO_ALBUM;
			$target->log_club_id = $club_id;
			$target->title = get_label('Pictures of [0]', $name);
			$target->picture(new Picture(ALBUM_PICTURE), $name, 0);
			break;

		case USER_PIC_CODE:
			list ($name, $flags, $target->icon, $club_id) = Db::record(get_label('user'),
				'SELECT n.name, u.flags, u.icon, u.club_id FROM users u' .
				' JOIN names n ON n.id = u.name_id AND (n.langs & ' . $_lang . ') <> 0' .
				' WHERE u.id = ?', $id);
			check_permissions(PERMISSION_OWNER | PERMISSION_CLUB_MANAGER, $id, $club_id);
			$target->dir = $root . USER_PICS_DIR;
			$target->of_a_user = true;
			$target->table = 'users';
			$target->key = array('id' => $id);
			$target->log_object = LOG_OBJECT_USER;
			$target->title = get_label('Pictures of [0]', $name);
			$target->picture(new Picture(USER_PICTURE), $name, $flags);
			$target->note_who_shows_what();
			break;

		case USER_CLUB_PIC_CODE:
			$target->none_title = get_label('Use the account picture');
			check_permissions(PERMISSION_CLUB_MANAGER, $secondary_id);
			list ($name, $user_icon, $club_name, $target->icon) = Db::record(get_label('user'),
				'SELECT nu.name, u.icon, nc.name, cu.icon FROM users u' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' JOIN clubs c ON c.id = ?' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & ' . $_lang . ') <> 0' .
				' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = c.id' .
				' WHERE u.id = ?', $secondary_id, $id);
			$target->dir = $root . USER_PICS_DIR;
			$target->of_a_user = true;
			$target->table = 'club_regs';
			$target->key = array('user_id' => $id, 'club_id' => $secondary_id);
			$target->log_object = LOG_OBJECT_USER;
			$target->log_club_id = $secondary_id;
			$target->title = get_label('Photo of [0] for [1]', $name, $club_name);
			$pic = new Picture(USER_CLUB_PICTURE, new Picture(USER_PICTURE));
			$pic->set($id, $name, 0, $target->icon, 'c' . $secondary_id)->set($id, $name, 0, $user_icon);
			$target->picture($pic, $name, 0, 'c' . $secondary_id);
			$target->note_who_shows_what();
			break;

		case USER_EVENT_PIC_CODE:
			$target->none_title = get_label('Use the account picture');
			list ($club_id, $tournament_id) = Db::record(get_label('event'), 'SELECT club_id, tournament_id FROM events WHERE id = ?', $secondary_id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $secondary_id, $tournament_id);
			list ($name, $user_icon, $event_name, $target->icon, $tournament_icon, $club_icon) = Db::record(get_label('user'),
				'SELECT nu.name, u.icon, ne.name, eu.icon, tu.icon, cu.icon FROM users u' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' JOIN events e ON e.id = ?' .
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & ' . $_lang . ') <> 0' .
				' LEFT OUTER JOIN event_regs eu ON eu.user_id = u.id AND eu.event_id = e.id' .
				' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = e.tournament_id' .
				' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = e.club_id' .
				' WHERE u.id = ?', $secondary_id, $id);
			$target->dir = $root . USER_PICS_DIR;
			$target->of_a_user = true;
			$target->table = 'event_regs';
			$target->key = array('user_id' => $id, 'event_id' => $secondary_id);
			$target->log_object = LOG_OBJECT_USER;
			$target->log_club_id = $club_id;
			$target->title = get_label('Photo of [0] for [1]', $name, $event_name);
			$pic = new Picture(USER_EVENT_PICTURE,
				new Picture(USER_TOURNAMENT_PICTURE,
				new Picture(USER_CLUB_PICTURE,
				new Picture(USER_PICTURE))));
			$pic->set($id, $name, 0, $target->icon, 'e' . $secondary_id)->
				set($id, $name, 0, $tournament_icon, 't' . $tournament_id)->
				set($id, $name, 0, $club_icon, 'c' . $club_id)->
				set($id, $name, 0, $user_icon);
			$target->picture($pic, $name, 0, 'e' . $secondary_id);
			$target->note_who_shows_what();
			break;

		case USER_TOURNAMENT_PIC_CODE:
			$target->none_title = get_label('Use the account picture');
			list ($club_id) = Db::record(get_label('tournament'), 'SELECT club_id FROM tournaments WHERE id = ?', $secondary_id);
			check_permissions(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER, $club_id, $secondary_id);
			list ($name, $user_icon, $tournament_name, $target->icon, $club_icon) = Db::record(get_label('user'),
				'SELECT nu.name, u.icon, nt.name, tu.icon, cu.icon FROM users u' .
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & ' . $_lang . ') <> 0' .
				' JOIN tournaments t ON t.id = ?' .
				' JOIN names nt ON nt.id = t.name_id AND (nt.langs & ' . $_lang . ') <> 0' .
				' LEFT OUTER JOIN tournament_regs tu ON tu.user_id = u.id AND tu.tournament_id = t.id' .
				' LEFT OUTER JOIN club_regs cu ON cu.user_id = u.id AND cu.club_id = t.club_id' .
				' WHERE u.id = ?', $secondary_id, $id);
			$target->dir = $root . USER_PICS_DIR;
			$target->of_a_user = true;
			$target->table = 'tournament_regs';
			$target->key = array('user_id' => $id, 'tournament_id' => $secondary_id);
			$target->log_object = LOG_OBJECT_USER;
			$target->log_club_id = $club_id;
			$target->title = get_label('Photo of [0] for [1]', $name, $tournament_name);
			$pic = new Picture(USER_TOURNAMENT_PICTURE,
				new Picture(USER_CLUB_PICTURE,
				new Picture(USER_PICTURE)));
			$pic->set($id, $name, 0, $target->icon, 't' . $secondary_id)->
				set($id, $name, 0, $club_icon, 'c' . $club_id)->
				set($id, $name, 0, $user_icon);
			$target->picture($pic, $name, 0, 't' . $secondary_id);
			$target->note_who_shows_what();
			break;

		default:
			throw new Exc(get_label('Unknown [0]', get_label('picture')));
	}

	if (!is_null($target->icon))
	{
		$target->icon = (int)$target->icon;
	}
	return $target;
}

?>
