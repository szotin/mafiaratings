<?php

require_once __DIR__ . '/seating.php';

//-------------------------------------------------------------------------------------------------------
// The colour a number is painted in, and the matrix that is made of them.
//
// A seating shares everything out as evenly as it can - the meetings between players, the seat
// numbers each of them gets - so what matters about a number is not the number but how far it is
// from what the seating owes everybody. A value at the average is white and says nothing; greener
// means more often than it should be, redder less often. Whoever is getting a tournament ready
// looks for the colour, not for the digits.
//
// Both halves live here because three pages and two views are painted the same way: the PvP matrix
// of a tournament's seating and of a stored one, seating_matrix.php, and the numbers stats of both
// seating pages.
//
// The matrix has a second subject: who sits next to whom. There a square holds the games a pair
// sits side by side, and what it owes is not the same for every pair - two ninths of the games
// those two share a table - so the colour is how many whole games the pair is over or under its
// own share, white within one game of it. A pair that never shares a table has no square to
// speak of, and gets a grey one.
//-------------------------------------------------------------------------------------------------------

// The scale: what is white, how far from it the colours go, and the colour of any one value.
class SeatingHeat
{
	public $average = 0;
	public $low = 0;     // the band that stays white - the average rounded both ways
	public $high = 0;
	public $min = 0;     // the values really there, which the colours are spread over
	public $max = 0;

	// $values: every number that will be painted, as a flat list. The average is the mean of
	// them, which is what the seating owes each of them.
	function __construct($values)
	{
		$values = array_values((array)$values);
		if (empty($values))
		{
			return;
		}

		$this->average = array_sum($values) / count($values);
		$this->low = (int)floor($this->average);
		$this->high = (int)ceil($this->average);
		$this->min = (int)min($values);
		$this->max = (int)max($values);
		// The white band is part of the scale even where no value happens to land in it.
		$this->min = min($this->min, $this->low);
		$this->max = max($this->max, $this->high);
	}

	// White at the average, and away from it towards red below and green above. The step furthest
	// from the average is the strongest colour and the rest are shares of it, so a seating that
	// keeps close to the average is pale all over and one that does not is not.
	//
	// The colours are quiet on purpose: this is a table to be read, and a wall of pillar-box red
	// and grass green is harder to read than the digits alone. Even the strongest of them stops
	// short of the colour it is going towards.
	function style($v)
	{
		$white = array(255, 255, 255);
		if ($v >= $this->low && $v <= $this->high)
		{
			return 'background: #ffffff;';
		}
		if ($v < $this->low)
		{
			$target = array(214, 96, 96);
			$span = max(1, $this->low - $this->min);
			$t = ($this->low - $v) / $span;
		}
		else
		{
			$target = array(92, 168, 112);
			$span = max(1, $this->max - $this->high);
			$t = ($v - $this->high) / $span;
		}
		// The first step away from the average is worth seeing even where there are five of them,
		// and the last one stays short of the full colour.
		$t = 0.3 + 0.6 * min(1, $t);

		$rgb = array();
		for ($i = 0; $i < 3; ++$i)
		{
			$rgb[] = (int)round($white[$i] + ($target[$i] - $white[$i]) * $t);
		}
		// White letters only where the colour is dark enough to carry them, by what the eye makes
		// of it rather than by how far the value is from the average. Quiet colours rarely get
		// there, which is why the rule is here rather than a colour written next to each of them.
		$luminance = (0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2]) / 255;
		return 'background: rgb(' . implode(',', $rgb) . ');' . ($luminance < 0.45 ? ' color: #ffffff;' : '');
	}
}

// Who sits with whom, and how often, as a square: the players of a seating down the left and
// across the top, and in every square the number of games that pair plays at the same table -
// or, asked for the neighbours, the number of games the pair sits side by side.
class SeatingMatrix
{
	public $players = 0;
	public $tables = 0;
	public $games = '';      // games per player, or "least-most" where they differ
	public $average = 0;

	private $order = array();   // the ids of the players, in the order the axes put them
	private $names = array();   // id => what is written on the axes
	private $counts = array();  // counts[a][b] - how often they meet
	private $by_numbers;        // a seating that knows no people: short axes, no turned names
	private $heat = null;
	private $neighbours;        // the squares hold the games side by side, not the games together
	private $meetings = array(); // then: meetings[a][b] - how often they share a table at all

	// $rounds[game][table][seat] holds whatever stands for a player - a user id, a place number -
	// and 0 where nobody holds the place. $names says what to write for each of them.
	function __construct($rounds, $names, $by_numbers = false, $neighbours = false)
	{
		$this->names = $names;
		$this->by_numbers = $by_numbers;
		$this->neighbours = $neighbours;
		$this->meetings = seating_meeting_counts($rounds);
		$this->counts = $neighbours ? seating_neighbour_counts($rounds) : $this->meetings;

		// Who is in it, how many tables it runs and how many games each of them plays. Only the
		// players really seated count: a place nobody holds meets nobody and has nothing to say.
		$plays = array();
		foreach ((array)$rounds as $round)
		{
			$this->tables = max($this->tables, count((array)$round));
			foreach ((array)$round as $table)
			{
				foreach ((array)$table as $id)
				{
					$id = (int)$id;
					if ($id > 0)
					{
						$plays[$id] = (isset($plays[$id]) ? $plays[$id] : 0) + 1;
					}
				}
			}
		}
		if (empty($plays))
		{
			return;
		}

		$this->order = array_keys($plays);
		$this->players = count($this->order);
		$least = min($plays);
		$most = max($plays);
		$this->games = ($least == $most) ? (string)$least : ($least . '-' . $most);

		if ($this->by_numbers)
		{
			sort($this->order, SORT_NUMERIC);
		}
		else
		{
			$sort_names = $this->names;
			usort($this->order, function($a, $b) use ($sort_names)
			{
				$an = isset($sort_names[$a]) ? $sort_names[$a] : '';
				$bn = isset($sort_names[$b]) ? $sort_names[$b] : '';
				return strcmp(mb_strtolower($an, 'UTF-8'), mb_strtolower($bn, 'UTF-8'));
			});
		}

		// Every square off the diagonal, the pairs that never meet among them as the zeroes they
		// are: that is what the matrix shows and what the colours are measured against.
		$values = array();
		foreach ($this->order as $a)
		{
			foreach ($this->order as $b)
			{
				if ($a == $b)
				{
					continue;
				}
				if (!$this->neighbours)
				{
					$values[] = isset($this->counts[$a][$b]) ? (int)$this->counts[$a][$b] : 0;
				}
				else if (isset($this->meetings[$a][$b]))
				{
					$values[] = $this->level($a, $b);
				}
			}
		}
		$this->heat = new SeatingHeat($values);
		$this->average = $this->heat->average;
		if ($this->neighbours)
		{
			// Measured from each pair's own share, so the white is at nought whatever the
			// average of the squares happens to be.
			$this->heat->low = 0;
			$this->heat->high = 0;
			$this->heat->min = min($this->heat->min, 0);
			$this->heat->max = max($this->heat->max, 0);
		}
	}

	// How many whole games a pair sits side by side over its share (or, below nought, under
	// it): two ninths of the games the two share a table. Within one game of the share is 0.
	private function level($a, $b)
	{
		$together = isset($this->meetings[$a][$b]) ? (int)$this->meetings[$a][$b] : 0;
		$beside = isset($this->counts[$a][$b]) ? (int)$this->counts[$a][$b] : 0;
		$over = $beside - 2 * $together / 9;
		return (int)($over >= 0 ? floor($over) : ceil($over));
	}

	function isEmpty()
	{
		return $this->players <= 0;
	}

	function show()
	{
		if ($this->isEmpty())
		{
			echo '<p>' . get_label('There is no seating for this round yet.') . '</p>';
			return;
		}
		$this->showStyle();
		$this->showMatrix();
		if ($this->neighbours)
		{
			// What the squares are: a number of games side by side means little until it is said,
			// and a grey square without one means nothing at all until it is.
			echo '<p>' . get_label('How often the players sit side by side.') . '<br>';
			echo get_label('A grey square: these two never sit at the same table.') . '</p>';
		}
	}

	private function showStyle()
	{
		echo '<style>';
		// Scrolled as one piece, with the names staying put at the edges. border-collapse has to
		// be separate for that: a collapsed border belongs to no cell, and a sticky cell carrying
		// one leaves it behind as it moves.
		echo '.sm-wrap { overflow: auto; max-height: calc(100vh - 220px); border: 1px solid #c0cccc; background: #ffffff; }';
		echo 'table.sm { border-collapse: separate; border-spacing: 0; font-size: 11px; }';
		echo 'table.sm th, table.sm td { border-right: 1px solid #e4ecec; border-bottom: 1px solid #e4ecec; }';
		echo 'table.sm td { width: 26px; min-width: 26px; height: 24px; text-align: center; color: #303030; }';
		echo 'table.sm th { background: #eef6f6; font-weight: normal; }';
		echo 'table.sm th.sm-row { position: sticky; left: 0; z-index: 2; text-align: right; padding: 0 6px; white-space: nowrap; }';
		echo 'table.sm th.sm-col { position: sticky; top: 0; z-index: 2; vertical-align: bottom; padding: 3px 0; }';
		echo 'table.sm th.sm-tall { height: 110px; }';
		echo 'table.sm th.sm-tall span { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; display: inline-block; }';
		echo 'table.sm th.sm-corner { position: sticky; top: 0; left: 0; z-index: 3; }';
		echo 'table.sm td.sm-d { background: #000000; }';
		echo 'table.sm td.sm-n { background: #eef0f0; }';
		echo 'table.sm th.sm-hl { background: #cfe8f3; font-weight: bold; }';
		// A class for each value rather than a style on each square: a tournament of forty makes
		// sixteen hundred squares, and they are drawn in a dozen colours between them.
		for ($v = $this->heat->min; $v <= $this->heat->max; ++$v)
		{
			echo 'table.sm td.sm-v' . $v . ' { ' . $this->heat->style($v) . ' }';
		}
		echo '</style>';
	}

	private function showMatrix()
	{
		$head_class = $this->by_numbers ? 'sm-col' : 'sm-col sm-tall';

		echo '<div class="sm-wrap"><table id="sm" class="sm">';
		echo '<tr><th class="sm-corner"></th>';
		foreach ($this->order as $i => $id)
		{
			$name = isset($this->names[$id]) ? $this->names[$id] : (string)$id;
			echo '<th class="' . $head_class . '" id="sm-c' . $i . '">';
			echo $this->by_numbers ? htmlspecialchars($name) : ('<span>' . htmlspecialchars($name) . '</span>');
			echo '</th>';
		}
		echo '</tr>';

		foreach ($this->order as $r => $a)
		{
			$name = isset($this->names[$a]) ? $this->names[$a] : (string)$a;
			echo '<tr><th class="sm-row" id="sm-r' . $r . '">' . htmlspecialchars($name) . '</th>';
			foreach ($this->order as $c => $b)
			{
				if ($a == $b)
				{
					// Nobody meets himself; a black square says so and gives the eye the
					// diagonal to read the rest against.
					echo '<td class="sm-d" data-r="' . $r . '" data-c="' . $c . '"></td>';
					continue;
				}
				$v = isset($this->counts[$a][$b]) ? (int)$this->counts[$a][$b] : 0;
				if ($this->neighbours)
				{
					if (!isset($this->meetings[$a][$b]))
					{
						// They never share a table, so there is nobody to sit beside.
						echo '<td class="sm-n" data-r="' . $r . '" data-c="' . $c . '"></td>';
						continue;
					}
					// The number is the games side by side; how many they share a table is the
					// other half of what it means, and is there for whoever points at it.
					echo '<td class="sm-v' . $this->level($a, $b) . '" title="' . $v . ' / ' . (int)$this->meetings[$a][$b] . '" data-r="' . $r . '" data-c="' . $c . '">' . $v . '</td>';
					continue;
				}
				echo '<td class="sm-v' . $v . '" data-r="' . $r . '" data-c="' . $c . '">' . $v . '</td>';
			}
			echo '</tr>';
		}
		echo '</table></div>';
	}

	// The name at the head of the row and of the column light up under the mouse: a square in the
	// middle of forty is otherwise a number belonging to nobody in particular. A page puts this in
	// its js(); it does nothing where there is no matrix on the page.
	static function script()
	{
		return '
		(function()
		{
			var table = document.getElementById("sm");
			if (!table)
			{
				return;
			}
			var row = null, col = null;

			function light(cell, on)
			{
				if (!cell)
				{
					return;
				}
				cell.className = on ? (cell.className + " sm-hl") : cell.className.replace(" sm-hl", "");
			}

			table.addEventListener("mouseover", function(e)
			{
				var td = e.target;
				while (td && td !== table && td.nodeName !== "TD")
				{
					td = td.parentNode;
				}
				if (!td || td.nodeName !== "TD")
				{
					return;
				}
				var r = document.getElementById("sm-r" + td.getAttribute("data-r"));
				var c = document.getElementById("sm-c" + td.getAttribute("data-c"));
				if (r !== row)
				{
					light(row, false);
					row = r;
					light(row, true);
				}
				if (c !== col)
				{
					light(col, false);
					col = c;
					light(col, true);
				}
			});

			table.addEventListener("mouseleave", function()
			{
				light(row, false);
				light(col, false);
				row = null;
				col = null;
			});
		})();
';
	}
}

?>
