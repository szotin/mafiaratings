<?php

require_once 'include/db.php';
require_once 'include/constants.php';
require_once 'include/localization.php'; // Db says "Can not connect to the database" with get_label()

$id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;

list($games_count) = Db::record(null, 'SELECT count(*) FROM games WHERE event_id = ? AND (flags & ' . (GAME_FLAG_COUNTED | GAME_FLAG_CANCELED) . ') = ' . GAME_FLAG_COUNTED, $id);

$params = $_GET;
$query_str = http_build_query($params);
$dest = ($games_count > 0 ? 'event_standings' : 'event_info') . '.php';
header('Location: ' . $dest . ($query_str ? '?' . $query_str : ''));
exit;

?>
