<?php

require_once __DIR__ . '/constants.php';

define('CLUB_PICTURE', 0);
define('EVENT_PICTURE', 1);
define('TOURNAMENT_PICTURE', 2);
define('SERIES_PICTURE', 3);
define('ADDRESS_PICTURE', 4);
define('USER_PICTURE', 5);
define('LEAGUE_PICTURE', 6);
define('ALBUM_PICTURE', 7);
define('USER_CLUB_PICTURE', 8);
define('USER_EVENT_PICTURE', 9);
define('USER_TOURNAMENT_PICTURE', 10);

// What one picture of a set is called. Slot 0 is the file <id>.png and slot n is <id>-<n>.png,
// with the thumbnail and the icon built from each beside it in tnails/ and icons/ under the same
// name. The whole of the model is below.
function icon_filename($id, $icon)
{
	return $id . ((int)$icon > 0 ? '-' . (int)$icon : '') . '.png';
}

// A picture of an object - its logo, a player's photo - and where to find it.
//
// An object keeps a set of up to ICON_COUNT pictures and one of them is current. The set lives in
// the object's own directory under pics/ as the files <id>.png, <id>-1.png, <id>-2.png and so on:
// the number is the slot, and slot 0 is the file with no number, which is what every picture on
// the site was called before there were sets. Each of them has a thumbnail and an icon beside it
// in tnails/ and icons/ under the same name, built on upload by build_pic_tnail().
//
// The object's icon column says which slot is the current one: NULL for an object with no picture
// at all, otherwise a number from 0 to ICON_COUNT - 1. Which of the sixteen slots exist is read
// off the disk and not out of the database - see icon_slots() in include/image.php. That is the
// whole of the bookkeeping. The three flag bits that used to hold a version of the one picture an
// object could have are free now (marked available in include/constants.php): the url carries the
// time the file was written instead, which is the same answer to the browser cache and costs the
// database nothing. It is needed because a deleted picture frees its slot and the next upload
// takes it, so a name is not by itself a promise that the picture is new.
//
// A player's custom photo for a club, an event or a tournament is not a set of its own: it is one
// of the player's own pictures, and the registration row's icon column points into the player's
// set. So USER_CLUB_PICTURE, USER_EVENT_PICTURE and USER_TOURNAMENT_PICTURE all draw out of
// pics/user/ with the player's id, exactly as USER_PICTURE does; what differs is only where the
// slot number was read from. The secondary id - 'c' and the club id, 'e' and the event id, 't'
// and the tournament id - no longer has anything to do with the file name. It stays because the
// picture still needs to know which competition it is the photo for, to link to the right page
// and to be found on the page by the dialog that changes it.
//
// A picture with nothing in it falls back to the next one in the chain ($alt): an event photo to
// the tournament's, the tournament's to the club's, the club's to the player's own - and the end
// of the chain falls back to the drawing in images/ that stands for the type.
class Picture
{
	private $type;
	private $pic_dir;
	private $def_filename;
	private $type_code;

	private $id;
	private $secondary_id;
	private $name;
	private $flags;
	private $icon;
	private $alt;

	public function __construct($type, $alt = NULL)
	{
		$this->type = $type;
		switch ($type)
		{
			case CLUB_PICTURE:
				$this->pic_dir = CLUB_PICS_DIR;
				$this->def_filename = 'club.png';
				$this->type_code = CLUB_PIC_CODE;
				break;
			case EVENT_PICTURE:
				$this->pic_dir = EVENT_PICS_DIR;
				$this->def_filename = 'event.png';
				$this->type_code = EVENT_PIC_CODE;
				break;
			case TOURNAMENT_PICTURE:
				$this->pic_dir = TOURNAMENT_PICS_DIR;
				$this->def_filename = 'tournament.png';
				$this->type_code = TOURNAMENT_PIC_CODE;
				break;
			case SERIES_PICTURE:
				$this->pic_dir = SERIES_PICS_DIR;
				$this->def_filename = 'series.png';
				$this->type_code = SERIES_PIC_CODE;
				break;
			case ADDRESS_PICTURE:
				$this->pic_dir = ADDRESS_PICS_DIR;
				$this->def_filename = 'address.png';
				$this->type_code = ADDRESS_PIC_CODE;
				break;
			case USER_PICTURE:
				$this->pic_dir = USER_PICS_DIR;
				$this->def_filename = 'user.png';
				$this->type_code = USER_PIC_CODE;
				break;
			case LEAGUE_PICTURE:
				$this->pic_dir = LEAGUE_PICS_DIR;
				$this->def_filename = 'league.png';
				$this->type_code = LEAGUE_PIC_CODE;
				break;
			case ALBUM_PICTURE:
				$this->pic_dir = ALBUM_PICS_DIR;
				$this->def_filename = 'album.png';
				$this->type_code = ALBUM_PIC_CODE;
				break;
			case USER_CLUB_PICTURE:
				$this->pic_dir = USER_PICS_DIR;
				$this->def_filename = 'user.png';
				$this->type_code = USER_CLUB_PIC_CODE;
				break;
			case USER_EVENT_PICTURE:
				$this->pic_dir = USER_PICS_DIR;
				$this->def_filename = 'user.png';
				$this->type_code = USER_EVENT_PIC_CODE;
				break;
			case USER_TOURNAMENT_PICTURE:
				$this->pic_dir = USER_PICS_DIR;
				$this->def_filename = 'user.png';
				$this->type_code = USER_TOURNAMENT_PIC_CODE;
				break;
			default:
				$this->pic_dir = NULL;
				$this->def_filename = NULL;
				break;
		}

		$this->id = NULL;
		$this->secondary_id = NULL;
		$this->name = NULL;
		$this->flags = 0;
		$this->icon = NULL;
		$this->alt = $alt;
	}

	// $icon is the object's icon column: NULL when it has no picture, otherwise the slot of the
	// current one. $flags is still needed - the closed and canceled overlays are drawn out of it.
	public function set($id, $name, $flags, $icon, $secondary_id = NULL)
	{
		$this->id = $id;
		$this->secondary_id = $secondary_id;
		$this->name = $name;
		$this->flags = (int)$flags;
		$this->icon = is_null($icon) ? NULL : (int)$icon;
		return $this->alt;
	}

	public function reset()
	{
		$this->id = NULL;
		$this->secondary_id = NULL;
		$this->name = NULL;
		$this->flags = 0;
		$this->icon = NULL;
		return $this->alt;
	}

	// What the picture is of. Whatever has to tell one object from another without caring which
	// kind it is asks here - the colour the initials are drawn on, say.
	public function object_id()
	{
		return $this->id;
	}

	// What the dialog that changes a picture looks it up by on the page: the kind of picture it is,
	// of what, and - for a photo of a player in a competition - which competition. Every copy of the
	// same picture on the page carries it, so that changing it redraws all of them at once.
	public function code()
	{
		return $this->type_code . $this->id . (is_null($this->secondary_id) ? '' : $this->secondary_id);
	}

	public function has_image($own_only = false)
	{
		if (!is_null($this->id) && $this->id > 0 && !is_null($this->icon))
		{
			return true;
		}
		if (!$own_only &&!is_null($this->alt))
		{
			return $this->alt->has_image();
		}
		return false;
	}

	// The name of the current picture of the set in $dir - 'icons/136-3.png' and the like - or NULL
	// when the object has no picture of its own.
	private function _filename($dir)
	{
		if (is_null($this->id) || $this->id <= 0 || is_null($this->icon))
		{
			return NULL;
		}
		return $this->pic_dir . $dir . $this->id . ($this->icon > 0 ? '-' . $this->icon : '') . '.png';
	}

	// A slot is freed when its picture is deleted and the next upload takes it, so the same name
	// can stand for a picture the browser has already seen and cached. The time the file was
	// written settles it: a new picture gets a url the browser has never asked for. file_exists()
	// and filemtime() read one stat of the file between them - the second comes out of the cache
	// php keeps for the request.
	private function _version($filename)
	{
		$path = __DIR__ . '/../' . $filename;
		if (!file_exists($path))
		{
			return '';
		}
		return '?' . filemtime($path);
	}

	private function _url($dir)
	{
		$filename = $this->_filename($dir);
		if (!is_null($filename))
		{
			return get_server_url(false) . '/' . $filename . $this->_version($filename);
		}
		if (!is_null($this->alt))
		{
			return $this->alt->_url($dir);
		}
		return NULL;
	}

	public function url($dir)
	{
		if (is_null($this->id) || $this->id <= 0)
		{
			return get_server_url(false) . '/images/transp.png';
		}

		$url = $this->_url($dir);
		if (is_null($url))
		{
			return get_server_url(false) . '/images/' . $dir . $this->def_filename;
		}
		return $url;
	}

	public function title()
	{
		if (isset($this->custom_title))
		{
			return $this->custom_title;
		}
		for ($alt = $this->alt; !is_null($alt); $alt = $alt->alt)
		{
			if (!is_null($alt->id) && $alt->id >= 0)
			{
				if (is_null($this->name) || $this->name == $alt->name)
				{
					return $alt->name;
				}
				return $this->name . ': ' . $alt->name;
			}
		}
		return $this->name;
	}

	public function hyperlink()
	{
		switch ($this->type)
		{
			case CLUB_PICTURE:
				return 'club_main.php?bck=1&id=' . $this->id;
			case EVENT_PICTURE:
				return 'event.php?bck=1&id=' . $this->id;
			case TOURNAMENT_PICTURE:
				return 'tournament.php?bck=1&id=' . $this->id;
			case SERIES_PICTURE:
				return 'series_standings.php?bck=1&id=' . $this->id;
			case ADDRESS_PICTURE:
				return 'address_info.php?bck=1&id=' . $this->id;
			case USER_PICTURE:
			case USER_CLUB_PICTURE:
				return 'user_info.php?bck=1&id=' . $this->id;
			case LEAGUE_PICTURE:
				return 'league_main.php?bck=1&id=' . $this->id;
			case ALBUM_PICTURE:
				return 'album_photos.php?bck=1&id=' . $this->id;
			case USER_EVENT_PICTURE:
				return 'event_player.php?bck=1&user_id=' . $this->id . '&id=' . substr($this->secondary_id, 1);
			case USER_TOURNAMENT_PICTURE:
				return 'tournament_player.php?bck=1&user_id=' . $this->id . '&id=' . substr($this->secondary_id, 1);
		}
		return '';
	}

	public function show($dir, $with_link, $width = 0, $height = 0, $attributes = NULL, $overlay = NULL)
	{
		global $_lang;

		$w = $width;
		$h = $height;
		if ($dir == ICONS_DIR)
		{
			if ($w <= 0)
			{
				$w = ICON_WIDTH;
			}
			if ($h <= 0)
			{
				$h = ICON_HEIGHT;
			}
		}
		else if ($dir == TNAILS_DIR)
		{
			if ($w <= 0)
			{
				$w = TNAIL_WIDTH;
			}
			if ($h <= 0)
			{
				$h = TNAIL_HEIGHT;
			}
		}

		if ($width <= 0 && $height <= 0)
		{
			$width = $w;
			$height = $h;
		}

		$close_link = '';
		if ($with_link && !is_null($this->id) && $this->id > 0)
		{
			echo '<a href="' . $this->hyperlink() . '">';
			$close_link = '</a>';
		}

		$title = $this->title();
		$code = $this->code();
		echo '<span style="position:relative;"><img code="' . $code . '" src="';
		echo $this->url($dir);
		echo '" title="' . $title . '" alt="" border="0"';

		if ($width > 0)
		{
			echo ' width="' . $width . '"';
		}
		if ($height > 0)
		{
			echo ' height="' . $height . '"';
		}
		if ($attributes != NULL)
		{
			echo ' ' . $attributes;
		}
		echo '>';

		switch ($this->type)
		{
			case CLUB_PICTURE:
				if ($this->flags & CLUB_FLAG_CLOSED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/closed.png" title="' . $title . ' (' . get_label('closed') . ')" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			case EVENT_PICTURE:
				if ($this->flags & EVENT_FLAG_CANCELED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/cancelled.png" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;" title="' . $title . '"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			case TOURNAMENT_PICTURE:
				if ($this->flags & TOURNAMENT_FLAG_CANCELED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/cancelled.png" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;" title="' . $title . '"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			case SERIES_PICTURE:
				if ($this->flags & SERIES_FLAG_CANCELED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/cancelled.png" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;" title="' . $title . '"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			case ADDRESS_PICTURE:
				if ($this->flags & ADDRESS_FLAG_NOT_USED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/closed.png" title="' . $title . ' (' . get_label('closed') . ')" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			case LEAGUE_PICTURE:
				if ($this->flags & LEAGUE_FLAG_CLOSED)
				{
					echo '<img src="images/' . $dir . get_lang_code($_lang) . '/closed.png" title="' . $title . ' (' . get_label('closed') . ')" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;"';
					if ($width > 0)
					{
						echo ' width="' . $width . '"';
					}
					if ($height > 0)
					{
						echo ' height="' . $height . '"';
					}
					echo '>';
				}
				break;
			default:
				break;
		}
		if ($overlay != NULL)
		{
			echo '<img src="images/' . $dir . get_lang_code($_lang) . '/' . $overlay . '" style="position:absolute; left:50%; margin-left:-' . ($w / 2) . 'px;"';
			if ($width > 0)
			{
				echo ' width="' . $width . '"';
			}
			if ($height > 0)
			{
				echo ' height="' . $height . '"';
			}
			echo '>';
		}
		echo '</span>' . $close_link;
	}
}

?>
