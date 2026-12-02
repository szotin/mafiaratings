<?php

// The logs of the site for the monthly review of them, which runs in the cloud and can reach the
// site only over HTTPS. Not for people: no session, no page - the key in the X-Logs-Key header
// (LOGS_API_KEY in include/api_keys.php; when it is not set, the script answers 404 to everybody).
//
// op=list         - the logs as JSON: every error_log of the site, the put-aside error_log_*.bak,
//                   and logs/*.log of the background scripts, with their size and time.
// op=get&path=... - one of them as plain text; offset and length (bytes) read a part of a big one.
// op=bak&path=... - renames an error_log to error_log_<date>.bak next to it, once it has been read,
//                   so the next month starts from an empty log. GarbageCollector archives those.
//
// Only the files op=list names can be read or renamed - nothing else of the server is reachable.

require_once __DIR__ . '/../../include/api_keys.php';

define('LOGS_ROOT', realpath(__DIR__ . '/../..'));
define('LOGS_MAX_LENGTH', 20 * 1024 * 1024);

function logs_fail($code, $message)
{
	http_response_code($code);
	header('Content-Type: text/plain; charset=utf-8');
	echo $message;
	exit;
}

// Directories PHP of this site never runs in, or that are not this site at all.
function logs_skip_dir($name)
{
	return in_array($name, array('pics', 'bak', 'vip-89.org', 'blackcat', 'sessions', '.git'));
}

// path => info for every log there is to read.
function logs_list()
{
	$files = array();
	$it = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator(LOGS_ROOT, FilesystemIterator::SKIP_DOTS),
			function ($info, $path, $it)
			{
				if ($info->isDir())
				{
					return !$info->isLink() && !logs_skip_dir($info->getFilename());
				}
				return true;
			}),
		RecursiveIteratorIterator::LEAVES_ONLY,
		RecursiveIteratorIterator::CATCH_GET_CHILD);
	$root_len = strlen(LOGS_ROOT) + 1;
	foreach ($it as $path => $info)
	{
		$name = $info->getFilename();
		$rel = str_replace('\\', '/', substr($path, $root_len));
		if ($name == 'error_log')
		{
			$kind = 'error_log';
		}
		else if (preg_match('/^error_log_\d{4}-\d{2}-\d{2}(-\d+)?\.bak$/', $name))
		{
			$kind = 'error_log_bak';
		}
		else if (preg_match('#^logs/[^/]+\.log$#', $rel))
		{
			$kind = 'script_log';
		}
		else
		{
			continue;
		}
		$files[$rel] = array('path' => $rel, 'kind' => $kind, 'size' => $info->getSize(), 'mtime' => gmdate('Y-m-d\TH:i:s\Z', $info->getMTime()));
	}
	ksort($files);
	return $files;
}

if (!defined('LOGS_API_KEY') || LOGS_API_KEY == '')
{
	logs_fail(404, 'Not found');
}
$key = isset($_SERVER['HTTP_X_LOGS_KEY']) ? $_SERVER['HTTP_X_LOGS_KEY'] : '';
if (!hash_equals(LOGS_API_KEY, $key))
{
	logs_fail(403, 'Forbidden');
}

$op = isset($_REQUEST['op']) ? $_REQUEST['op'] : 'list';
if ($op == 'list')
{
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('now' => gmdate('Y-m-d\TH:i:s\Z'), 'files' => array_values(logs_list())), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
	exit;
}

$path = isset($_REQUEST['path']) ? $_REQUEST['path'] : '';
$files = logs_list();
if (!isset($files[$path]))
{
	logs_fail(404, 'No such log: ' . $path);
}
$file = $files[$path];
$full = LOGS_ROOT . '/' . $path;

if ($op == 'get')
{
	$offset = isset($_REQUEST['offset']) ? max(0, (int)$_REQUEST['offset']) : 0;
	$length = isset($_REQUEST['length']) ? (int)$_REQUEST['length'] : LOGS_MAX_LENGTH;
	$length = max(0, min($length, LOGS_MAX_LENGTH));
	header('Content-Type: text/plain; charset=utf-8');
	header('X-Log-Size: ' . $file['size']);
	$f = fopen($full, 'rb');
	if ($f === false)
	{
		logs_fail(500, 'Cannot open ' . $path);
	}
	fseek($f, $offset);
	$left = $length;
	while ($left > 0 && !feof($f))
	{
		$chunk = fread($f, min($left, 1024 * 1024));
		if ($chunk === false || $chunk === '')
		{
			break;
		}
		echo $chunk;
		$left -= strlen($chunk);
	}
	fclose($f);
	exit;
}

if ($op == 'bak')
{
	if ($file['kind'] != 'error_log')
	{
		logs_fail(400, 'Only an error_log is put aside: ' . $path);
	}
	$dir = dirname($full);
	$base = 'error_log_' . gmdate('Y-m-d');
	$name = $base . '.bak';
	for ($i = 2; file_exists($dir . '/' . $name); ++$i)
	{
		$name = $base . '-' . $i . '.bak';
	}
	if (!rename($full, $dir . '/' . $name))
	{
		logs_fail(500, 'Cannot rename ' . $path);
	}
	header('Content-Type: application/json; charset=utf-8');
	$rel_dir = dirname($path);
	echo json_encode(array('renamed' => $path, 'to' => ($rel_dir == '.' ? '' : $rel_dir . '/') . $name), JSON_UNESCAPED_SLASHES);
	exit;
}

logs_fail(400, 'Unknown op: ' . $op);

?>
