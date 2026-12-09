<?php

require_once 'include/updater.php';
require_once 'include/image.php';

// A one-off. The custom photo of a player in a club, an event or a tournament used to be a file of
// its own - pics/user/<user_id>-c<club_id>.png and the like - and is now one of the sixteen slots
// of the player's own set of pictures, pointed at by the icon column of the registration row. This
// renames the files and writes the slots down.
//
// Run it with -dry first: it then only says what it would do. Run it again without, until it says
// the task is done. Then delete the script and its log, here and on the server - there is nothing
// left for it to do once the pictures have moved.
//
// The three flag bits of a registration that used to hold a version of its picture are freed here.
// Until this runs they are the only thing that says which registrations wear a custom photo at
// all, which is why db/alter236.sql left them alone while it freed all the others.

define('CLUB_REG_ICON_BITS', 0x1c0);
define('EVENT_REG_ICON_BITS', 0x70);
define('TOURNAMENT_REG_ICON_BITS', 0x70);

class ConvertIcons extends Updater
{
	private $dry;

	function __construct()
	{
		parent::__construct(__FILE__);
		$this->dry = isset($_REQUEST['dry']) || (isset($_SERVER['argv']) && in_array('-dry', $_SERVER['argv']));
		if ($this->dry)
		{
			// A dry run leaves nothing behind. The task file is what says how far the script has got,
			// and a dry run has got nowhere - left there, it would make the real run think the work
			// was already done.
			$task_file = __DIR__ . '/convert_icons.task.txt';
			$forget_task = function() use ($task_file) { if (file_exists($task_file)) { unlink($task_file); } };
			$forget_task();
			register_shutdown_function($forget_task);
		}
	}

	// Said at the start of every run rather than in the constructor: the page of a run opens the
	// session before it prints anything, and a constructor that printed first left php complaining
	// that the headers had already gone out - see Updater::run().
	private function say_dry()
	{
		if ($this->dry)
		{
			$this->important('A dry run: nothing is renamed and nothing is written.');
		}
	}

	function pictures_run_start()
	{
		$this->say_dry();
	}

	function bits_run_start()
	{
		$this->say_dry();
	}

	// Which registrations the three tables keep, and what their pictures used to be called.
	private function reg_tables()
	{
		return array(
			array('club_regs', 'club_id', 'c', CLUB_REG_ICON_BITS),
			array('event_regs', 'event_id', 'e', EVENT_REG_ICON_BITS),
			array('tournament_regs', 'tournament_id', 't', TOURNAMENT_REG_ICON_BITS));
	}

	private function move_file($dir, $from, $to)
	{
		foreach (array(SOURCE_DIR, TNAILS_DIR, ICONS_DIR) as $sub_dir)
		{
			if (file_exists($dir . $sub_dir . $from))
			{
				rename($dir . $sub_dir . $from, $dir . $sub_dir . $to);
			}
		}
	}

	private function delete_file($dir, $filename)
	{
		foreach (array(SOURCE_DIR, TNAILS_DIR, ICONS_DIR) as $sub_dir)
		{
			if (file_exists($dir . $sub_dir . $filename))
			{
				unlink($dir . $sub_dir . $filename);
			}
		}
	}

	// The photos of one player. Every file of theirs in the old naming goes into a free slot of
	// their set, and the registration that wore it points at the slot instead. A photo that no
	// registration wears any more is moved all the same: it is one of the player's pictures now,
	// simply not the one that is on. The ones in use go first, so that they are the ones that get
	// a slot when the set has few left.
	private function convert_user($user_id)
	{
		$dir = USER_PICS_DIR;
		$worn = array();
		foreach ($this->reg_tables() as $reg)
		{
			list ($table, $column, $letter, $bits) = $reg;
			$query = new DbQuery('SELECT ' . $column . ' FROM ' . $table . ' WHERE user_id = ? AND (flags & ' . $bits . ') <> 0', $user_id);
			while ($row = $query->next())
			{
				$worn[$letter . (int)$row[0]] = array($table, $column, (int)$row[0]);
			}
		}

		$old = array();
		foreach (glob($dir . $user_id . '-*.png') as $file)
		{
			$filename = basename($file);
			if (preg_match('/^' . $user_id . '-([cet]\d+)\.png$/', $filename, $match))
			{
				$old[$filename] = $match[1];
			}
		}

		$ordered = array();
		foreach ($old as $filename => $key)
		{
			if (isset($worn[$key]))
			{
				$ordered[$filename] = $key;
			}
		}
		foreach ($old as $filename => $key)
		{
			if (!isset($worn[$key]))
			{
				$ordered[$filename] = $key;
			}
		}

		$taken = array();
		foreach (icon_slots($dir, $user_id) as $slot)
		{
			$taken[$slot] = true;
		}

		foreach ($ordered as $filename => $key)
		{
			$slot = -1;
			for ($i = 0; $i < ICON_COUNT; ++$i)
			{
				if (!isset($taken[$i]))
				{
					$slot = $i;
					break;
				}
			}
			if ($slot < 0)
			{
				$this->important('Player ' . $user_id . ': the set is full, ' . $filename . ' is deleted.');
				if (!$this->dry)
				{
					$this->delete_file($dir, $filename);
				}
				continue;
			}
			$taken[$slot] = true;
			$to = icon_filename($user_id, $slot);
			$this->info('Player ' . $user_id . ': ' . $filename . ' -> ' . $to . (isset($worn[$key]) ? ', worn in ' . $worn[$key][0] : ', worn by nothing'));
			if ($this->dry)
			{
				continue;
			}
			$this->move_file($dir, $filename, $to);
			if (isset($worn[$key]))
			{
				list ($table, $column, $value) = $worn[$key];
				Db::exec(get_label('user'), 'UPDATE ' . $table . ' SET icon = ? WHERE user_id = ? AND ' . $column . ' = ?', $slot, $user_id, $value);
			}
		}
	}

	//-------------------------------------------------------------------------------------------------------
	// ConvertIcons.pictures
	//-------------------------------------------------------------------------------------------------------
	// One player is one item. Who has a photo to move is read off the disk once, at the start: the
	// database says which photos are worn, the file names say which exist.
	function pictures_task_start()
	{
		$users = array();
		foreach (glob(USER_PICS_DIR . '*-*.png') as $file)
		{
			if (preg_match('/^(\d+)-[cet]\d+\.png$/', basename($file), $match))
			{
				$users[(int)$match[1]] = true;
			}
		}
		$users = array_keys($users);
		sort($users);
		$this->vars->users = $users;
		$this->important('Custom photos of ' . count($users) . ' players to move.');
	}

	function pictures_task($items_count)
	{
		$count = 0;
		while ($count < $items_count && count($this->vars->users) > 0)
		{
			$users = $this->vars->users;
			$user_id = (int)array_shift($users);
			$this->vars->users = $users;
			$this->convert_user($user_id);
			++$count;
			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// ConvertIcons.bits
	//-------------------------------------------------------------------------------------------------------
	// And the bits are free. A registration can have them set with no file to show for it - a photo
	// deleted by hand - so they are cleared everywhere, not only where something was moved.
	function bits_task($items_count)
	{
		foreach ($this->reg_tables() as $reg)
		{
			list ($table, $column, $letter, $bits) = $reg;
			list ($count) = Db::record(get_label('user'), 'SELECT count(*) FROM ' . $table . ' WHERE (flags & ' . $bits . ') <> 0');
			$this->important($table . ': ' . $count . ' registrations still carry a picture version.');
			if (!$this->dry && $count > 0)
			{
				Db::exec(get_label('user'), 'UPDATE ' . $table . ' SET flags = flags & ~' . $bits);
			}
		}
		return 0;
	}
}

$updater = new ConvertIcons();
$updater->run();

?>
