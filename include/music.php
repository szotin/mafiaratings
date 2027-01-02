<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/security.php';

// The music the game plays at night - see js/src/game-music.js and db/alter254.sql. A collection belongs to a user,
// who alone hears it, or to nobody: a common collection of the administrators, which everybody logged in can pick.

// The kinds of files a track can be, by their extension, and what they are given out as.
function music_types()
{
	return array(
		'mp3' => 'audio/mpeg',
		'm4a' => 'audio/mp4',
		'aac' => 'audio/aac',
		'ogg' => 'audio/ogg',
		'oga' => 'audio/ogg',
		'opus' => 'audio/ogg',
		'wav' => 'audio/wav',
		'flac' => 'audio/flac');
}

// The directory of the tracks of the collections of $user_id - NULL for the common ones - from the root of the site.
function music_dir($user_id)
{
	return __DIR__ . '/../' . MUSIC_DIR . (is_null($user_id) ? 0 : (int)$user_id) . '/';
}

function music_track_path($user_id, $track_id, $ext)
{
	return music_dir($user_id) . (int)$track_id . '.' . $ext;
}

// The collection a change is asked for: its owner (NULL - a common collection), once the one asking may change it -
// the owner, or an administrator for a common one.
function music_check_collection($collection_id)
{
	list ($user_id) = Db::record(get_label('music collection'), 'SELECT user_id FROM music_collections WHERE id = ?', $collection_id);
	music_check_owner($user_id);
	return $user_id;
}

function music_check_owner($user_id)
{
	if (is_null($user_id))
	{
		check_permissions(PERMISSION_ADMIN);
	}
	else
	{
		check_permissions(PERMISSION_OWNER, (int)$user_id);
	}
}

// Whether the one logged in may add music of their own: a referee of a club (an administrator too). The music takes much
// room on the disk of the site, and it is for the one who runs games; the others pick a common collection.
function music_may_add()
{
	return is_permitted(PERMISSION_CLUB_REFEREE, ANY_ID);
}

// A new collection or a new track of $user_id - NULL for the common ones, which music_check_owner() leaves to the
// administrators. Deleting and renaming are not checked: one who is not a referee any more can still clear their music.
function music_check_may_add($user_id)
{
	if (!is_null($user_id) && !music_may_add())
	{
		throw new Exc(get_label('Only the referees of the clubs can upload music.'));
	}
}

// Whether the one logged in may hear the tracks of a collection of $user_id: their own, or a common one.
function music_can_hear($user_id)
{
	global $_profile;
	if ($_profile == NULL)
	{
		return false;
	}
	return is_null($user_id) || $_profile->user_id == $user_id;
}

// How much the collections of $user_id take, in bytes.
function music_used($user_id)
{
	list ($used) = Db::record(get_label('music collection'), 'SELECT IFNULL(SUM(t.size), 0) FROM music_tracks t JOIN music_collections c ON c.id = t.collection_id WHERE c.user_id = ?', $user_id);
	return (int)$used;
}

// The collections the game of $user_id can play: theirs first, then the common ones. Each is array(id, name, is_common).
function music_collections_for($user_id)
{
	$collections = array();
	$query = new DbQuery('SELECT id, name, user_id FROM music_collections WHERE user_id = ? OR user_id IS NULL ORDER BY user_id IS NULL, name', $user_id);
	while ($row = $query->next())
	{
		list ($id, $name, $owner) = $row;
		$collections[] = array((int)$id, $name, is_null($owner));
	}
	return $collections;
}

// The tracks of a collection the game plays: id, duration. Empty when the one logged in may not hear it.
function music_tracks_for_game($collection_id)
{
	$tracks = array();
	$query = new DbQuery('SELECT c.user_id FROM music_collections c WHERE c.id = ?', $collection_id);
	if (!($row = $query->next()) || !music_can_hear($row[0]))
	{
		return $tracks;
	}
	$query = new DbQuery('SELECT id, duration, name FROM music_tracks WHERE collection_id = ? ORDER BY position, id', $collection_id);
	while ($row = $query->next())
	{
		$track = new stdClass();
		$track->id = (int)$row[0];
		$track->duration = (int)$row[1];
		$track->name = $row[2]; // the referee can pick the next one - see musicChoose() in js/src/game-music.js
		$tracks[] = $track;
	}
	return $tracks;
}

function music_size_text($bytes)
{
	return number_format($bytes / 1048576, 1) . ' ' . get_label('MB');
}

function music_duration_text($seconds)
{
	if ($seconds <= 0)
	{
		return '';
	}
	return floor($seconds / 60) . ':' . sprintf('%02d', $seconds % 60);
}

// The page of the collections of $user_id - NULL for the common ones (music.php), a user for theirs (the tab Game of the settings, account_game.php).
// What is done on it is done by js/src/music.js.
function show_music_collections($user_id)
{
	$owner = is_null($user_id) ? 'null' : (int)$user_id;
	$collections = array();
	if (is_null($user_id))
	{
		$query = new DbQuery('SELECT id, name FROM music_collections WHERE user_id IS NULL ORDER BY name');
	}
	else
	{
		$query = new DbQuery('SELECT id, name FROM music_collections WHERE user_id = ? ORDER BY name', $user_id);
	}
	while ($row = $query->next())
	{
		$collections[] = array((int)$row[0], $row[1], array());
	}
	foreach ($collections as &$c)
	{
		$query = new DbQuery('SELECT id, name, size, duration FROM music_tracks WHERE collection_id = ? ORDER BY position, id', $c[0]);
		while ($row = $query->next())
		{
			$c[2][] = $row;
		}
	}
	unset($c);

	// One who is not a referee of a club any more keeps what they have uploaded - to listen to, to rename, to delete.
	$may_add = is_null($user_id) || music_may_add();

	echo '<audio id="music-snd"></audio>';
	if ($may_add)
	{
		echo '<p><button class="icon" onclick="music.createCollection(' . $owner . ')" title="' . get_label('Create [0]', get_label('music collection')) . '">' . PageBase::icon('plus') . '</button> ' . get_label('Create [0]', get_label('music collection')) . '</p>';
	}
	else
	{
		echo '<p>' . get_label('Only the referees of the clubs can upload music.') . '</p>';
	}

	foreach ($collections as $c)
	{
		list ($collection_id, $name, $tracks) = $c;
		echo '<table class="bordered" width="100%" id="music-' . $collection_id . '">';
		echo '<tr class="darker"><th width="84" align="left">';
		if ($may_add)
		{
			echo '<button class="icon" onclick="music.upload(' . $collection_id . ')" title="' . get_label('Upload music') . '">' . PageBase::icon('upload') . '</button>';
		}
		echo '<button class="icon" onclick="music.renameCollection(' . $collection_id . ')" title="' . get_label('Edit [0]', get_label('music collection')) . '">' . PageBase::icon('edit') . '</button>';
		echo '<button class="icon" onclick="music.deleteCollection(' . $collection_id . ')" title="' . get_label('Delete [0]', get_label('music collection')) . '">' . PageBase::icon('trash') . '</button>';
		echo '</th><th align="left" colspan="3"><span id="music-name-' . $collection_id . '">' . htmlspecialchars($name, ENT_QUOTES) . '</span>';
		echo '<input type="file" id="music-file-' . $collection_id . '" multiple accept="audio/*,.' . implode(',.', array_keys(music_types())) . '" style="display:none" onchange="music.filesChosen(' . $collection_id . ')">';
		echo '</th></tr>';
		foreach ($tracks as $t)
		{
			list ($track_id, $track_name, $size, $duration) = $t;
			echo '<tr class="light">';
			echo '<td width="84">';
			echo '<button class="icon" id="music-play-' . $track_id . '" onclick="music.play(' . $track_id . ')" title="' . get_label('Listen') . '">' . PageBase::icon('play') . '</button>';
			echo '<button class="icon" onclick="music.renameTrack(' . $track_id . ')" title="' . get_label('Edit [0]', get_label('track')) . '">' . PageBase::icon('edit') . '</button>';
			echo '<button class="icon" onclick="music.deleteTrack(' . $track_id . ')" title="' . get_label('Delete [0]', get_label('track')) . '">' . PageBase::icon('trash') . '</button>';
			echo '</td>';
			echo '<td id="music-track-' . $track_id . '">' . htmlspecialchars($track_name, ENT_QUOTES) . '</td>';
			echo '<td width="60" align="right">' . music_duration_text((int)$duration) . '</td>';
			echo '<td width="80" align="right">' . music_size_text((int)$size) . '</td>';
			echo '</tr>';
		}
		if (count($tracks) == 0 && $may_add)
		{
			echo '<tr class="light"><td colspan="4">' . get_label('No music here yet. Upload some - several files at once can be chosen.') . '</td></tr>';
		}
		echo '<tbody id="music-progress-' . $collection_id . '"></tbody>';
		echo '</table><p></p>';
	}

	if (!is_null($user_id))
	{
		echo '<p>' . get_label('Used: [0] of [1].', music_size_text(music_used($user_id)), music_size_text(MUSIC_USER_QUOTA)) . '</p>';
	}
}

// What js/src/music.js needs to know: the size of a piece, the limits and its words.
function music_js_settings()
{
	$labels = array(
		'collectionName' => get_label('Name of the collection'),
		'trackName' => get_label('Name of the track'),
		'deleteCollection' => get_label('Delete the collection and all its music?'),
		'deleteTrack' => get_label('Delete the track?'),
		'tooBig' => get_label('The file is too big: [0] is the most.', music_size_text(MUSIC_TRACK_MAX_SIZE)),
		'notAudio' => get_label('This is not a music file.'),
		'cantPlay' => get_label('Uploaded, but this browser can not play it - it may stay silent on this device.'),
		'waiting' => get_label('waiting'),
		'done' => get_label('done'),
		// [0] and [1] are put in by js/src/music.js
		'uploading' => get_label('Uploading [0] of [1]'),
		'failed' => get_label('Not uploaded: [0]'),
		'listen' => get_label('Listen'),
		'stop' => get_label('Stop'));
	// The button of a track that is playing stops it, and shows it - see music.play()
	$icons = array('play' => PageBase::icon('play'), 'pause' => PageBase::icon('pause'));
	return 'var _musicSettings = ' . json_encode(array(
		'chunk' => MUSIC_CHUNK_SIZE,
		'maxSize' => MUSIC_TRACK_MAX_SIZE,
		'types' => array_keys(music_types()),
		'icons' => $icons,
		'l' => $labels), JSON_UNESCAPED_UNICODE) . ';';
}

?>
