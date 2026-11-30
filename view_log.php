<?php

// The log of a maintenance task, for the administrators: the logs folder itself is closed to the
// web (logs/.htaccess), because what the scripts write there is nobody else's business.
//
// view_log.php?script=CompleteCompetitions&task=events shows logs/CompleteCompetitions.events.log.

require_once 'include/session.php';
require_once 'include/security.php';

initiate_session();

if (!is_permitted(PERMISSION_ADMIN))
{
	http_response_code(403);
	exit();
}

// Names only, so that nothing but a log of the logs folder can be asked for.
$script = isset($_REQUEST['script']) ? $_REQUEST['script'] : '';
$task = isset($_REQUEST['task']) ? $_REQUEST['task'] : '';
if (!preg_match('/^[A-Za-z0-9_]+$/', $script) || !preg_match('/^[A-Za-z0-9_]+$/', $task))
{
	http_response_code(400);
	exit();
}

$filename = __DIR__ . '/logs/' . $script . '.' . $task . '.log';
if (!is_file($filename))
{
	http_response_code(404);
	exit();
}

header('Content-Type: text/plain; charset=utf-8');
header('Content-Length: ' . filesize($filename));
readfile($filename);

?>
