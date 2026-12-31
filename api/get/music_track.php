<?php

require_once '../../include/music.php';

// A track of the music the game plays at night, to the one who may hear it: the owner of its collection, or anybody
// logged in for a common collection - see include/music.php. The files themselves are not for the web
// (music/.htaccess). The game takes a track whole before it is needed (js/src/game-music.js); a player that asks for
// a part of it (Range) gets that part.
//
//     api/get/music_track.php?id=<track id>

initiate_session();

$track_id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
$query = new DbQuery('SELECT c.user_id, t.ext FROM music_tracks t JOIN music_collections c ON c.id = t.collection_id WHERE t.id = ?', $track_id);
$row = $query->next();
if (!$row || !music_can_hear($row[0]))
{
	http_response_code(404);
	exit();
}
list ($user_id, $ext) = $row;
$path = music_track_path($user_id, $track_id, $ext);
if (!file_exists($path))
{
	http_response_code(404);
	exit();
}

// The session is not needed any more: held open, it would keep every other request of this user waiting until
// the whole file is sent.
session_write_close();

$size = filesize($path);
$start = 0;
$end = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m))
{
	if ($m[1] === '' && $m[2] !== '')
	{
		$start = max(0, $size - (int)$m[2]);
	}
	else
	{
		$start = (int)$m[1];
		if ($m[2] !== '')
		{
			$end = min($end, (int)$m[2]);
		}
	}
	if ($start > $end || $start >= $size)
	{
		http_response_code(416);
		header('Content-Range: bytes */' . $size);
		exit();
	}
	http_response_code(206);
	header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

$types = music_types();
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . ($end - $start + 1));
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=86400');

$file = fopen($path, 'rb');
fseek($file, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($file))
{
	$data = fread($file, min(65536, $left));
	if ($data === false)
	{
		break;
	}
	echo $data;
	$left -= strlen($data);
	flush();
}
fclose($file);

?>
