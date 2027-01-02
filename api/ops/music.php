<?php

require_once '../../include/api.php';
require_once '../../include/music.php';

define('CURRENT_VERSION', 0);

// The collections of music the game plays at night, and their tracks - see include/music.php. A track goes up in
// pieces (upload_start, upload_chunk, upload_finish), so that neither the limits of PHP on the server nor the size
// of a song stand in the way. What has come so far is kept in a file of its own in music/tmp/, and what it is for
// in the session of the one uploading it.
class ApiPage extends OpsApiPageBase
{
	private static function collection_name($name)
	{
		$name = trim($name);
		if ($name == '')
		{
			throw new Exc(get_label('Please enter [0].', get_label('Name of the collection')));
		}
		return mb_substr($name, 0, 128);
	}

	private static function track_name($name)
	{
		$name = trim($name);
		if ($name == '')
		{
			throw new Exc(get_label('Please enter [0].', get_label('Name of the track')));
		}
		return mb_substr($name, 0, 256);
	}

	private static function tmp_dir()
	{
		return __DIR__ . '/../../' . MUSIC_DIR . 'tmp/';
	}

	private static function make_dir($dir)
	{
		if (!is_dir($dir) && !mkdir($dir, 0755, true))
		{
			throw new Exc(get_label('Unable to create directory [0].', basename($dir)));
		}
	}

	// The upload of $token, as upload_start put it in the session.
	private static function upload($token)
	{
		if (!isset($_SESSION['music_uploads']) || !isset($_SESSION['music_uploads'][$token]))
		{
			throw new Exc(get_label('The upload is not found. Please upload the file again.'));
		}
		return $_SESSION['music_uploads'][$token];
	}

	// Pieces of files whose upload never finished.
	private static function remove_old_parts()
	{
		$files = glob(ApiPage::tmp_dir() . '*.part');
		if ($files === false)
		{
			return;
		}
		$old = time() - 86400;
		foreach ($files as $file)
		{
			if (filemtime($file) < $old)
			{
				unlink($file);
			}
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// create_collection
	//-------------------------------------------------------------------------------------------------------
	function create_collection_op()
	{
		$user_id = get_optional_param('user_id', NULL);
		$user_id = is_null($user_id) || (int)$user_id <= 0 ? NULL : (int)$user_id;
		music_check_owner($user_id);
		music_check_may_add($user_id);
		$name = ApiPage::collection_name(get_required_param('name'));

		Db::exec(get_label('music collection'), 'INSERT INTO music_collections (user_id, name) VALUES (?, ?)', $user_id, $name);
		list ($collection_id) = Db::record(get_label('music collection'), 'SELECT LAST_INSERT_ID()');
		$this->response['collection_id'] = (int)$collection_id;
	}

	function create_collection_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Create a collection of music the game plays at night.');
		$help->request_param('user_id', 'The user the collection is for: the one logged in, who must be a referee of a club. Only they hear it.', 'a common collection everybody can pick - admin permission is required.');
		$help->request_param('name', 'Name of the collection.');
		$help->response_param('collection_id', 'Id of the new collection.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change_collection
	//-------------------------------------------------------------------------------------------------------
	function change_collection_op()
	{
		$collection_id = (int)get_required_param('collection_id');
		music_check_collection($collection_id);
		$name = ApiPage::collection_name(get_required_param('name'));
		Db::exec(get_label('music collection'), 'UPDATE music_collections SET name = ? WHERE id = ?', $name, $collection_id);
	}

	function change_collection_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Rename a collection of music.');
		$help->request_param('collection_id', 'Collection id.');
		$help->request_param('name', 'New name of the collection.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_collection
	//-------------------------------------------------------------------------------------------------------
	function delete_collection_op()
	{
		$collection_id = (int)get_required_param('collection_id');
		$user_id = music_check_collection($collection_id);

		$files = array();
		$query = new DbQuery('SELECT id, ext FROM music_tracks WHERE collection_id = ?', $collection_id);
		while ($row = $query->next())
		{
			$files[] = music_track_path($user_id, $row[0], $row[1]);
		}

		// The tracks go with it (ON DELETE CASCADE), and the games set to play it play nothing (ON DELETE SET NULL).
		Db::exec(get_label('music collection'), 'DELETE FROM music_collections WHERE id = ?', $collection_id);
		foreach ($files as $file)
		{
			if (file_exists($file))
			{
				unlink($file);
			}
		}
	}

	function delete_collection_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Delete a collection of music with all its tracks.');
		$help->request_param('collection_id', 'Collection id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// upload_start
	//-------------------------------------------------------------------------------------------------------
	function upload_start_op()
	{
		$collection_id = (int)get_required_param('collection_id');
		$user_id = music_check_collection($collection_id);
		music_check_may_add($user_id); // upload_chunk and upload_finish go on only what this started
		$file_name = get_required_param('name');
		$size = (int)get_required_param('size');

		$ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
		if (!array_key_exists($ext, music_types()))
		{
			throw new Exc(get_label('This is not a music file.'));
		}
		if ($size <= 0 || $size > MUSIC_TRACK_MAX_SIZE)
		{
			throw new Exc(get_label('The file is too big: [0] is the most.', music_size_text(MUSIC_TRACK_MAX_SIZE)));
		}
		if (!is_null($user_id) && music_used($user_id) + $size > MUSIC_USER_QUOTA)
		{
			throw new Exc(get_label('There is no room for this file: your music takes [0] of [1].', music_size_text(music_used($user_id)), music_size_text(MUSIC_USER_QUOTA)));
		}

		ApiPage::make_dir(ApiPage::tmp_dir());
		ApiPage::remove_old_parts();
		$token = bin2hex(random_bytes(16));
		if (file_put_contents(ApiPage::tmp_dir() . $token . '.part', '') === false)
		{
			throw new Exc(get_label('Failed to upload [0].', $file_name));
		}

		$name = pathinfo($file_name, PATHINFO_FILENAME);
		if ($name == '')
		{
			$name = $file_name;
		}
		if (!isset($_SESSION['music_uploads']))
		{
			$_SESSION['music_uploads'] = array();
		}
		$_SESSION['music_uploads'][$token] = array('collection_id' => $collection_id, 'name' => ApiPage::track_name($name), 'ext' => $ext, 'size' => $size);
		$this->response['token'] = $token;
	}

	function upload_start_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Start uploading a track to a collection of music. The file goes up in pieces with upload_chunk, and upload_finish makes a track of it.');
		$help->request_param('collection_id', 'Collection id.');
		$help->request_param('name', 'Name of the file. Its extension says what it is: ' . implode(', ', array_keys(music_types())) . '. The name of the track is the name of the file without it.');
		$help->request_param('size', 'Size of the file in bytes. At most ' . MUSIC_TRACK_MAX_SIZE . '; the music of a user takes at most ' . MUSIC_USER_QUOTA . ' in all.');
		$help->response_param('token', 'The upload, for upload_chunk and upload_finish.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// upload_chunk
	//-------------------------------------------------------------------------------------------------------
	function upload_chunk_op()
	{
		$token = get_required_param('token');
		$upload = ApiPage::upload($token);
		music_check_collection($upload['collection_id']);
		$offset = (int)get_required_param('offset');

		if (!isset($_FILES['chunk']) || $_FILES['chunk']['error'] || !is_uploaded_file($_FILES['chunk']['tmp_name']))
		{
			throw new Exc(get_label('Failed to upload [0].', $upload['name']));
		}
		$part = ApiPage::tmp_dir() . $token . '.part';
		clearstatcache();
		$have = file_exists($part) ? filesize($part) : -1;
		if ($have < 0 || $offset > $have)
		{
			throw new Exc(get_label('The upload is not found. Please upload the file again.'));
		}
		$chunk = file_get_contents($_FILES['chunk']['tmp_name']);
		if ($offset + strlen($chunk) > $upload['size'])
		{
			throw new Exc(get_label('The file is too big: [0] is the most.', music_size_text($upload['size'])));
		}

		// A piece sent again - its answer was lost on the way - is written over what came of it the first time.
		$file = fopen($part, 'c');
		if ($file === false || !ftruncate($file, $offset) || fseek($file, $offset) != 0 || fwrite($file, $chunk) === false)
		{
			throw new Exc(get_label('Failed to upload [0].', $upload['name']));
		}
		fclose($file);
		$this->response['received'] = $offset + strlen($chunk);
	}

	function upload_chunk_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'A piece of a track being uploaded - see upload_start.');
		$help->request_param('token', 'The upload from upload_start.');
		$help->request_param('offset', 'Where in the file the piece goes: the bytes received so far. A piece sent again is written over the one sent before.');
		$help->request_param('chunk', 'The piece, as multipart/form-data. At most ' . MUSIC_CHUNK_SIZE . ' bytes makes sure the server takes it.');
		$help->response_param('received', 'The bytes of the file received so far.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// upload_finish
	//-------------------------------------------------------------------------------------------------------
	function upload_finish_op()
	{
		$token = get_required_param('token');
		$upload = ApiPage::upload($token);
		$collection_id = $upload['collection_id'];
		$user_id = music_check_collection($collection_id);
		$duration = max(0, (int)get_optional_param('duration', 0));

		$part = ApiPage::tmp_dir() . $token . '.part';
		clearstatcache();
		if (!file_exists($part) || filesize($part) != $upload['size'])
		{
			throw new Exc(get_label('Failed to upload [0].', $upload['name']));
		}
		if (!is_null($user_id) && music_used($user_id) + $upload['size'] > MUSIC_USER_QUOTA)
		{
			unlink($part);
			unset($_SESSION['music_uploads'][$token]);
			throw new Exc(get_label('There is no room for this file: your music takes [0] of [1].', music_size_text(music_used($user_id)), music_size_text(MUSIC_USER_QUOTA)));
		}

		Db::begin();
		list ($position) = Db::record(get_label('music collection'), 'SELECT IFNULL(MAX(position), 0) + 1 FROM music_tracks WHERE collection_id = ?', $collection_id);
		Db::exec(get_label('track'), 'INSERT INTO music_tracks (collection_id, name, ext, size, duration, position) VALUES (?, ?, ?, ?, ?, ?)',
			$collection_id, $upload['name'], $upload['ext'], $upload['size'], $duration, $position);
		list ($track_id) = Db::record(get_label('track'), 'SELECT LAST_INSERT_ID()');
		ApiPage::make_dir(music_dir($user_id));
		$path = music_track_path($user_id, $track_id, $upload['ext']);
		if (!rename($part, $path))
		{
			throw new Exc(get_label('Unable to move uploaded file [0] to the destination path', $upload['name']));
		}
		chmod($path, 0644);
		Db::commit();

		unset($_SESSION['music_uploads'][$token]);
		$this->response['track_id'] = (int)$track_id;
	}

	function upload_finish_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Make a track of a file uploaded with upload_start and upload_chunk.');
		$help->request_param('token', 'The upload from upload_start.');
		$help->request_param('duration', 'How long the track plays, in seconds.', '0 - unknown.');
		$help->response_param('track_id', 'Id of the new track.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// change_track
	//-------------------------------------------------------------------------------------------------------
	function change_track_op()
	{
		$track_id = (int)get_required_param('track_id');
		list ($collection_id) = Db::record(get_label('track'), 'SELECT collection_id FROM music_tracks WHERE id = ?', $track_id);
		music_check_collection($collection_id);
		$name = ApiPage::track_name(get_required_param('name'));
		Db::exec(get_label('track'), 'UPDATE music_tracks SET name = ? WHERE id = ?', $name, $track_id);
	}

	function change_track_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Rename a track of a collection of music.');
		$help->request_param('track_id', 'Track id.');
		$help->request_param('name', 'New name of the track.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// delete_track
	//-------------------------------------------------------------------------------------------------------
	function delete_track_op()
	{
		$track_id = (int)get_required_param('track_id');
		list ($collection_id, $ext) = Db::record(get_label('track'), 'SELECT collection_id, ext FROM music_tracks WHERE id = ?', $track_id);
		$user_id = music_check_collection($collection_id);
		Db::exec(get_label('track'), 'DELETE FROM music_tracks WHERE id = ?', $track_id);
		$path = music_track_path($user_id, $track_id, $ext);
		if (file_exists($path))
		{
			unlink($path);
		}
	}

	function delete_track_op_help()
	{
		$help = new ApiHelp(PERMISSION_OWNER, 'Delete a track of a collection of music.');
		$help->request_param('track_id', 'Track id.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Music Operations', CURRENT_VERSION);

?>
