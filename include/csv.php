<?php

//-------------------------------------------------------------------------------------------------------
// A table handed out as a CSV file: the standings of an event, a tournament or a series, all of
// it rather than the page of it on screen.
//
// A page that can do this shows csv_button() above its table. The button asks for the same
// address with csv=1, and the page answers it from send_file() - see PageBase::run() - with the
// file instead of itself, built from what the table on screen is built from.
//
// The file is the plain CSV every spreadsheet reads: commas between the cells, a dot in a number,
// no separators of thousands. A cell is text with no markup in it.
//-------------------------------------------------------------------------------------------------------

// The button that asks for the file: the address of the page as it is - the scoring system, the
// moment, the view - with csv=1 and without the page of the table, since the file has all of them.
function csv_button()
{
	return '<button class="icon" onclick="window.location = getUrlWithParams({csv: 1, page: undefined})" title="' . get_label('Export to CSV') . '">' . PageBase::icon('download') . '</button>';
}

// Whether it is the file that is asked for.
function csv_requested()
{
	return isset($_REQUEST['csv']);
}

// What goes into a cell. A name comes from the database as it was typed in, and some of them were
// typed in with the html of the page they came from - "V&amp;A" - so the markup goes and the
// entities are read back to what they stand for. A cell is one line with single spaces in it, and
// one holding a comma, a quote or a line break is quoted, the quotes inside it doubled.
function csv_cell($value)
{
	if (is_null($value))
	{
		return '';
	}
	$value = html_entity_decode(strip_tags((string)$value), ENT_QUOTES, 'UTF-8');
	$collapsed = preg_replace('/\s+/u', ' ', $value);
	$value = trim(is_null($collapsed) ? $value : $collapsed);
	if (strpbrk($value, ",\"\r\n") === false)
	{
		return $value;
	}
	return '"' . str_replace('"', '""', $value) . '"';
}

// A number as a spreadsheet reads it, rounded to $digits after the dot, with no zeros at its end.
// format_score() and format_gain() are made for a person and put commas between the thousands,
// which in a CSV would split one number into two cells.
function csv_number($number, $digits = 3)
{
	if (is_null($number) || $number === '')
	{
		return '';
	}
	$text = number_format((float)$number, $digits, '.', '');
	if (strpos($text, '.') !== false)
	{
		$text = rtrim(rtrim($text, '0'), '.');
	}
	if ($text == '-0')
	{
		$text = '0';
	}
	return $text;
}

class CsvTable
{
	private $lines = array();

	// A line of the table. Numbers are expected to come through csv_number() already; everything
	// else is made a cell here.
	function add($cells)
	{
		$line = array();
		foreach ($cells as $cell)
		{
			$line[] = csv_cell($cell);
		}
		$this->lines[] = implode(',', $line);
	}

	function text()
	{
		// CRLF and a byte order mark, as the seating sheet has them: Excel on Windows reads a
		// separated file without a mark as if it were in the local code page, which turns every
		// Cyrillic name into rubbish.
		return "\xEF\xBB\xBF" . implode("\r\n", $this->lines) . "\r\n";
	}

	// Hands the table out as a file named after $parts - the tournament, the event... - and
	// $fallback when none of them has a letter of the latin alphabet in it.
	function send($parts, $fallback)
	{
		send_download($this->text(), 'text/csv; charset=utf-8', $parts, '.csv', $fallback);
	}
}

// Sends $text as a file to save. The name is $parts put together with spaces, the ones that are
// empty left out, and $extension after it.
//
// A name may be in any alphabet, and a header carries bytes rather than text - hence the two forms
// of it: filename for a browser that reads only the plain one, filename* for everything of this
// century. See RFC 5987.
function send_download($text, $content_type, $parts, $extension, $fallback)
{
	$words = array();
	foreach ($parts as $part)
	{
		$part = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$part), ENT_QUOTES, 'UTF-8')));
		if ($part != '')
		{
			$words[] = $part;
		}
	}
	// Only letters, digits and the quietest punctuation: these may be called anything, and a
	// name is about to be put in a header and then saved as a file.
	$base = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} ._-]/u', '', implode(' ', $words))));
	$name = $base . $extension;

	// The plain name is for a browser that reads only that one. What is not ASCII is dropped
	// rather than turned into underscores - a Russian tournament would otherwise come out as a
	// row of them - and if nothing readable is left at all, the fallback stands in.
	$plain = trim(preg_replace('/ +/', ' ', preg_replace('/[^A-Za-z0-9._ -]/', ' ', $base)));
	// A word dropped from the middle can leave a hyphen or a dot hanging at either end.
	$plain = trim($plain, ' ._-');
	if (!preg_match('/[A-Za-z0-9]/', $plain))
	{
		$plain = $fallback;
	}
	$plain .= $extension;

	header('Content-Type: ' . $content_type);
	header('Content-Disposition: attachment; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode($name));
	header('Content-Length: ' . strlen($text));
	header('Cache-Control: no-store');
	echo $text;
}

?>
