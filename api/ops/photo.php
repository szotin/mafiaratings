<?php

require_once '../../include/api.php';
require_once '../../include/message.php';
require_once '../../include/notification.php';
require_once '../../include/photo_album.php';
require_once '../../include/image.php';

define('CURRENT_VERSION', 0);

class ApiPage extends OpsApiPageBase
{
	//-------------------------------------------------------------------------------------------------------
	// create
	//-------------------------------------------------------------------------------------------------------
	function create_op()
	{
		global $_profile;
		
		$album_id = (int)get_required_param('album_id', 0);
		$album = new PhotoAlbum($album_id);
		if (!$album->can_add())
		{
			throw new FatalExc(get_label('No permissions'));
		}
		
		Db::exec(
			get_label('photo'), 
			'INSERT INTO photos (user_id, viewers, album_id) VALUES (?, ?, ?)', 
			$_profile->user_id, $album->viewers, $album->id);

		list ($id) = Db::record(get_label('photo'), 'SELECT LAST_INSERT_ID()');
		upload_photo('photo', '../../' . PHOTOS_DIR, $id);
		$this->response['photo_id'] = $id;
	}
	
	function create_op_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_OWNER, 'Create a photo.');
		$help->request_param('album_id', 'Photo album this photo belongs to.');
		$help->request_param('photo', 'Photo file to be uploaded for multicast multipart/form-data.');
		$help->response_param('photo_id', 'Newly created photo id.');
		return $help;
	}

	//-------------------------------------------------------------------------------------------------------
	// comment
	//-------------------------------------------------------------------------------------------------------
	function comment_op()
	{
		global $_profile, $_lang;
		
		check_permissions(PERMISSION_USER);
		$photo_id = (int)get_required_param('id');
		$comment = prepare_message(get_required_param('comment'));
		$lang = detect_lang($comment);
		if ($lang == LANG_NO)
		{
			$lang = $_lang;
		}
		
		Db::exec(get_label('comment'), 'INSERT INTO photo_comments (time, user_id, comment, photo_id, lang) VALUES (UNIX_TIMESTAMP(), ?, ?, ?, ?)', $_profile->user_id, $comment, $photo_id, $lang);
		
		// Those who are on the photo and those who have commented on it, apart from the one who comments now.
		$query = new DbQuery(
			'(SELECT u.id, u.def_lang'.
			' FROM user_photos p'.
			' JOIN users u ON u.id = p.user_id'.
			' WHERE p.tag > 0 AND p.photo_id = ?)' .
			' UNION DISTINCT' .
			' (SELECT DISTINCT u.id, u.def_lang'.
			' FROM photo_comments c'.
			' JOIN users u ON c.user_id = u.id'.
			' WHERE c.photo_id = ?)',
			$photo_id, $photo_id);
		while ($row = $query->next())
		{
			list($user_id, $user_lang) = $row;
			if ($user_id == $_profile->user_id)
			{
				continue;
			}
			$text = in_lang($user_lang, function() use ($comment)
			{
				global $_profile;
				return get_label('[0] commented on the photo: [1]', notification_name($_profile->user_name), notification_quote($comment));
			});
			notify($user_id, NOTIFICATION_COMMENT_PHOTO, $photo_id, $text, 'photo.php?id=' . $photo_id);
		}
	}
	
	function comment_op_help()
	{
		$help = new ApiHelp(PERMISSION_USER, 'Comment photo.');
		$help->request_param('id', 'Photo id.');
		$help->request_param('comment', 'Comment text.');
		return $help;
	}
}

$page = new ApiPage();
$page->run('Photo Operations', CURRENT_VERSION);

?>