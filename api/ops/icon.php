<?php

require_once '../../include/api.php';
require_once '../../include/icon.php';

define('CURRENT_VERSION', 0);

// The one place that changes the set of pictures of an object, for every kind of object that has
// one. include/icon.php holds what the kinds differ in and include/picture.php explains the model.

// A slot read out of a request: a number inside the set, and nothing else.
function get_icon_param($name, $default = NULL)
{
	$value = get_optional_param($name, NULL);
	if (is_null($value) || $value === '')
	{
		return $default;
	}
	$icon = (int)$value;
	if ($icon < 0 || $icon >= ICON_COUNT || (string)$icon !== (string)$value)
	{
		throw new Exc(get_label('Unknown [0]', get_label('picture')));
	}
	return $icon;
}

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// upload
	//-------------------------------------------------------------------------------------------------------

	// Adds a picture to the set and answers which slot it went into. It becomes the current picture
	// of the object: a picture is uploaded to be worn, and the set it joins keeps the rest of them.
	function upload_op()
	{
		$type = get_required_param('type');
		$id = (int)get_required_param('id');
		$secondary_id = (int)get_optional_param('secondary_id', 0);

		$target = get_icon_target($type, $id, $secondary_id, '../../');
		$icon = upload_logo('picture', $target->dir, $target->id);

		Db::begin();
		$log_details = new stdClass();
		$log_details->icon = $icon;
		db_log($target->log_object, 'picture uploaded', $log_details, $target->log_id, $target->log_club_id);
		if ($icon !== $target->icon)
		{
			$target->write($icon);
		}
		Db::commit();

		$this->response['icon'] = $icon;
		$this->response['icon_url'] = $target->with($icon)->url(ICONS_DIR);
		$this->response['tnail_url'] = $target->with($icon)->url(TNAILS_DIR);
		$this->response['has_image'] = $target->with($icon)->has_image();
		$this->response['has_own_image'] = $target->with($icon)->has_image(true);
	}

	function upload_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Add a picture to the set of an object. An object keeps up to ' . ICON_COUNT . ' of them; the answer says which slot this one went into. The picture becomes the current one of the object - the change op is what puts another of the set on.');
		$help->request_param('type', 'What kind of picture it is, as one letter: <q>' . CLUB_PIC_CODE . '</q> a club, <q>' . LEAGUE_PIC_CODE . '</q> a league, <q>' . TOURNAMENT_PIC_CODE . '</q> a tournament, <q>' . SERIES_PIC_CODE . '</q> a series, <q>' . EVENT_PIC_CODE . '</q> an event, <q>' . ADDRESS_PIC_CODE . '</q> an address, <q>' . ALBUM_PIC_CODE . '</q> a photo album, <q>' . USER_PIC_CODE . '</q> a player, <q>' . USER_CLUB_PIC_CODE . '</q> a player in a club, <q>' . USER_EVENT_PIC_CODE . '</q> a player in an event, <q>' . USER_TOURNAMENT_PIC_CODE . '</q> a player in a tournament.');
		$help->request_param('id', 'Id of the object. For the three kinds that are a photo of a player in a competition it is the player, because the picture belongs to the player\'s own set.');
		$help->request_param('secondary_id', 'The club, the event or the tournament the photo is for.', 'only for the three kinds that are a photo of a player in a competition.');
		$help->request_param('picture', 'Png, jpeg or webp file to be uploaded for multicast multipart/form-data.');
		$help->response_param('icon', 'The slot the picture went into.');
		$help->response_param('icon_url', 'The url of the icon built from it.');
		$help->response_param('tnail_url', 'The url of the thumbnail built from it.');
		$help->response_param('has_image', 'Whether the object has a picture to show at all. It is always true here - one has just been uploaded - and is answered so that one answer is like the other.');
		$help->response_param('has_own_image', 'Whether the picture belongs to the object itself rather than being one it falls back to. Also always true here.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change
	//-------------------------------------------------------------------------------------------------------

	// Says which picture of the set the object wears now, and takes the pictures that are no longer
	// wanted out of the set.
	function change_op()
	{
		$type = get_required_param('type');
		$id = (int)get_required_param('id');
		$secondary_id = (int)get_optional_param('secondary_id', 0);

		$target = get_icon_target($type, $id, $secondary_id, '../../');
		$icon = get_icon_param('icon');

		$deleted = array();
		foreach (explode(',', get_optional_param('delete', '')) as $slot)
		{
			$slot = trim($slot);
			if ($slot === '')
			{
				continue;
			}
			$slot = (int)$slot;
			if ($slot < 0 || $slot >= ICON_COUNT)
			{
				throw new Exc(get_label('Unknown [0]', get_label('picture')));
			}
			// A picture goes out of the set only at the hands of someone who may change every place
			// it is showing - see IconTarget::note_who_shows_what().
			if (in_array($slot, $target->locked_slots))
			{
				throw new Exc(get_label('This picture cannot be deleted: the account of the player, or a club or competition you do not manage, is showing it.'));
			}
			$deleted[] = $slot;
		}

		Db::begin();
		if (count($deleted) > 0)
		{
			$target->forget($deleted);
			foreach ($deleted as $slot)
			{
				delete_icon($target->dir, $target->id, $slot);
			}
		}

		// A picture that is not there cannot be worn. It is not an error - the slot may be one of the
		// ones just deleted - the object simply has no picture of its own then.
		if (!is_null($icon) && !file_exists($target->dir . icon_filename($target->id, $icon)))
		{
			$icon = NULL;
		}

		if ($icon !== $target->icon || count($deleted) > 0)
		{
			$target->write($icon);
			$log_details = new stdClass();
			$log_details->icon = $icon;
			if (count($deleted) > 0)
			{
				$log_details->deleted = implode(', ', $deleted);
			}
			db_log($target->log_object, 'picture changed', $log_details, $target->log_id, $target->log_club_id);
		}
		Db::commit();

		$this->response['icon'] = $icon;
		$this->response['icon_url'] = $target->with($icon)->url(ICONS_DIR);
		$this->response['tnail_url'] = $target->with($icon)->url(TNAILS_DIR);
		$this->response['has_image'] = $target->with($icon)->has_image();
		$this->response['has_own_image'] = $target->with($icon)->has_image(true);
	}

	function change_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Pick the picture an object wears out of its set, and take the pictures that are no longer wanted out of the set.');
		$help->request_param('type', 'What kind of picture it is - the same letter the upload op takes.');
		$help->request_param('id', 'Id of the object, or of the player for a photo of a player in a competition.');
		$help->request_param('secondary_id', 'The club, the event or the tournament the photo is for.', 'only for the three kinds that are a photo of a player in a competition.');
		$help->request_param('icon', 'The slot of the picture the object wears, from 0 to ' . (ICON_COUNT - 1) . '.', 'the object wears no picture of its own.');
		$help->request_param('delete', 'The slots to take out of the set, separated by commas. A picture can be taken out only by someone who may change every place it is showing - the player\'s account, and each club, event and tournament that points at it - so that no competition loses a picture it picked.', 'the set is left as it is.');
		$help->response_param('icon', 'The slot of the picture the object wears now. It is empty when the object has no picture - which is also the answer when the slot asked for had no picture in it.');
		$help->response_param('icon_url', 'The url of the icon the object wears now - of the picture it falls back to when it has none of its own.');
		$help->response_param('tnail_url', 'The url of the thumbnail of the same picture.');
		$help->response_param('has_image', 'Whether the object has a picture to show at all. It is false when the object wears none of its own and has nothing to fall back to, and the urls then point at the default picture.');
		$help->response_param('has_own_image', 'Whether the picture belongs to the object itself rather than being one it falls back to. A cover is drawn from a picture of the object itself only.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Picture Operations', CURRENT_VERSION);

?>
