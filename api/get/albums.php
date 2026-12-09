<?php

require_once '../../include/api.php';
require_once '../../include/picture.php';

class Album
{
	public $id;
	public $name;
	public $icon_url;
	public $user_id;
	public $user_name;
	
	function __construct($row)
	{
		list($this->id, $this->name, $icon, $this->user_id, $this->user_name) = $row;
		
		$this->icon_url = '';
		if (!is_null($icon))
		{
			$this->icon_url = get_server_url() . '/' . ALBUM_PICS_DIR . TNAILS_DIR . icon_filename($this->id, $icon);
		}
	}
}

class Albums
{
	public $count;
	public $albums;
	
	function __construct($pos, $len)
	{
		global $club_id, $_lang;
		
		$where = new SQL('a.viewers = ' . FOR_EVERYONE . ' AND a.club_id = ?', $club_id);
		
		list ($this->count) = Db::record(get_label('photo album'), 'SELECT count(*) FROM photo_albums a WHERE ', $where);
		
		$query = new DbQuery(
			'SELECT a.id, a.name, a.icon, u.id, nu.name'.
			' FROM photo_albums a'.
			' JOIN users u ON u.id = a.user_id'.
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' WHERE ', $where); 
		$query->add(' ORDER BY a.id DESC LIMIT ' . $pos . ',' . $len);
		
		$this->albums = array();
		while ($row = $query->next())
		{
			$this->albums[] = new Album($row);
		}
	}
}

$pos = 0;
if (isset($_REQUEST['pos']))
{
	$pos = $_REQUEST['pos'];
}

$len = 20;
if (isset($_REQUEST['len']))
{
	$len = $_REQUEST['len'];
}

initiate_session();
$response = NULL;
try
{
	$response = new Albums($pos, $len);
}
catch (Exception $e)
{
	Exc::log($e, true);
	$response = new stdClass();
	$response->error = $e->getMessage();
}

echo json_encode($response);

?>