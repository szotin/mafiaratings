<?php

$URL_DETECTOR_PROTOCOLS = array('http://', 'https://', 'ftp://', 'mailto:');
$URL_DETECTOR_DOMAINS = array(
	'com',  'org', 'net',  'gov', 'edu',  'aero',   'asia', 'biz', 'cat', 'coop',
	'info', 'int', 'jobs', 'mil', 'mobi', 'museum', 'name', 'pro', 'tel', 'travel');
$URL_DETECTOR_DOMAINS2 = array (
	'a' => 'cdefgilmnoqrstuwxz', 
	'b' => 'abdefghijmnorstvwyz', 
	'c' => 'acdfghiklmnoruvxyz', 
	'd' => 'ejkmoz', 
	'e' => 'cegrstu', 
	'f' => 'ijkmor', 
	'g' => 'abdefghilmnpqrstuwy', 
	'h' => 'kmnrtu', 
	'i' => 'delmnoqrst', 
	'j' => 'emop', 
	'k' => 'eghimnprwyz', 
	'l' => 'abcikrstuvy', 
	'm' => 'acdeghklmnopqrstuvwxyz', 
	'n' => 'acefgilopruz', 
	'o' => 'm', 
	'p' => 'aefghklmnrstwy', 
	'q' => 'a', 
	'r' => 'eosuw', 
	's' => 'abcdeghijklmnortuvyz', 
	't' => 'cdfghjklmnoprtvwz', 
	'u' => 'agksyz', 
	'v' => 'aceginu', 
	'w' => 'fs', 
	'y' => 'et', 
	'z' => 'amw');

define('IS_URL_NO', 0);
define('IS_URL_YES', 1);
define('IS_URL_NO_PROTOCOL', 2);
define('IS_URL_IMG', 4);
define('IS_URL_VIDEO', 8);

function get_url_flags($url)
{
	$flags = IS_URL_YES;
	$len = strlen($url);
	if ($len < 5)
	{
		return $flags;
	}
	
	$url = strtolower($url);
	
	switch(substr($url, $len - 4, 4))
	{
		case '.jpg':
		case '.bmp':
		case '.png':
		case '.gif':
		case '.jpeg':
			$flags |= IS_URL_IMG;
			break;
		default:
			if (substr($url, $len - 5, 5) == '.jpeg')
			{
				$flags |= IS_URL_IMG;
			}
			break;
	}
	
	if (strpos($url, 'youtube.com/watch') !== false)
	{
		$flags |= IS_URL_VIDEO;
	}
	return $flags;
}

function is_url($str)
{
	global $URL_DETECTOR_PROTOCOLS, $URL_DETECTOR_DOMAINS, $URL_DETECTOR_DOMAINS2;
	
	$str = strtolower($str);
	foreach ($URL_DETECTOR_PROTOCOLS as $protocol)
	{
		if (strpos($str, $protocol) === 0)
		{
			return get_url_flags($str);
		}
	}
	
	$array = str_word_count($str, 2);
	$domain = '';
	foreach ($array as $pos => $word)
	{
		if ($pos == 0)
		{
			continue;
		}
		
		if (substr($str, $pos - 1, 1) != '.')
		{
			break;
		}
		$domain = $word;
	}
	
	$length = strlen($domain);
	if ($length == 2)
	{
		$first_letter = substr($domain, 0, 1);
		if (isset($URL_DETECTOR_DOMAINS2[$first_letter]))
		{
			$second_letter = substr($domain, 1, 1);
			if (strpos($URL_DETECTOR_DOMAINS2[$first_letter], $second_letter) !== false)
			{
				return get_url_flags($str) | IS_URL_NO_PROTOCOL;
			}
		}
	}
	else if ($length > 2 && $length <= 6)
	{
		foreach ($URL_DETECTOR_DOMAINS as $d)
		{
			if (strcmp($domain, $d) == 0)
			{
				return get_url_flags($str) | IS_URL_NO_PROTOCOL;
			}
		}
	}
	return IS_URL_NO;
}

// Whether it is an address to store and send to: one @ with something on either side, and no spaces,
// control characters, angle brackets or double quotes - "<b>x</b>@gmail.com" is not an address to go into
// the account and onto the pages. Nor the other characters that are something else in a header
// - , ; : ( ) [ ] \ - mail() takes "root,me@example.com" for two addresses and sends to both, one of them
// a mailbox on the hosting. Not filter_var(FILTER_VALIDATE_EMAIL): it refuses any letter that is not
// Latin - "jörg@example.de", which was always taken here, could be registered no more.
//
// The domain: words with dots between them, the last one - the zone - two letters or more, any of them.
// Not the zones of a list, as it was: the list knew the zones of up to six letters only, and
// "name@studio.photography" could not be registered. Letters of any alphabet - "мафия.рф" - or the same
// zone written in Latin, as the mail programs send it ("xn--p1ai").
function is_email($str)
{
	// Not valid UTF-8 - anywhere, not only in the zone (/u below): MySQL refuses such a string, or cuts
	// it where the bad byte is. Nor the spaces and the invisible characters that are not ASCII (\p{Z},
	// \p{Cf}, \p{Cc}): a non-breaking space, a zero-width one, a soft hyphen - an address copied from a
	// web page brings them along, it looks right, and no email gets there.
	if (!is_string($str) || !mb_check_encoding($str, 'UTF-8') ||
		preg_match('/[\x00-\x20\x7f<>"(),:;\[\]\\\\]|[\p{Z}\p{Cf}\p{Cc}]/u', $str) || substr_count($str, '@') != 1 ||
		$str[0] == '@' || substr($str, -1) == '@')
	{
		return false;
	}

	$domain = substr($str, strpos($str, '@') + 1);
	if ($domain[0] == '.' || strpos($domain, '..') !== false)
	{
		return false;
	}

	$dot_index = strrpos($domain, '.');
	if ($dot_index === false)
	{
		return false;
	}

	return preg_match('/^(\p{L}{2,}|xn--[a-z0-9-]+)$/iu', substr($domain, $dot_index + 1)) === 1;
}

function check_url($url)
{
	$url = trim($url);
	if ($url == '')
	{
		return $url;
	}
	$l_url = strtolower($url);
	$i = strpos($url, 'http');
	if ($i === false || $i > 0)
	{
		return 'http://' . $url;
	}
	return $url;
}

function parse_number_from_url($url, $str_before_number)
{
	$pos = strpos($url, $str_before_number);
	if ($pos === false)
	{
		return false;
	}
	$pos += strlen($str_before_number);
	
	$num = 0;
	while ($pos < strlen($url))
	{
		$code = ord($url[$pos]);
		if ($code < 48 || $code > 57)
		{
			break;
		}
		$num *= 10;
		$num += $code - 48;
		++$pos;
	}
	return $num;
}

?>