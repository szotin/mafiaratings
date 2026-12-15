<?php

require_once 'include/updater.php';
require_once 'include/url.php';

//-------------------------------------------------------------------------------------------------------
// Gives back the "+" to the addresses the link of the activation email took it from.
//
// email_request.php decoded the address of the link twice: "john+mafia@gmail.com" came in as
// "john+mafia@gmail.com" and was decoded once more into "john mafia@gmail.com" - and stored so, in the
// account. Such an address has one space, inside the part before the @ - something on either side of
// it - and with a "+" in its place it is a valid one. Spaces around an address are cut off instead: a
// "+" at its beginning would make it another mailbox. Only those are changed; an address with a space
// anywhere else, or more than one, is left alone and only counted - it did not come from there, and
// there is nothing to tell what it should be.
//
// Before it changes an account it appends the statement that puts the old address back to
// logs/fix_plus_emails.backup.sql - in logs/, which is closed to the web: it holds addresses. The log
// names the accounts by their ids only. Running it twice changes nothing the second time.
//
//     php fix_plus_emails.php -test -log_level 3 -dry
//     php fix_plus_emails.php -test -log_level 3
//
//     fix_plus_emails.php?dry=1
//     fix_plus_emails.php
//
// -dry (or dry=1) reports what would change without writing anything.
//-------------------------------------------------------------------------------------------------------
class FixPlusEmails extends Updater
{
	private $dryRun = false;

	function __construct()
	{
		parent::__construct(__FILE__);

		if (isset($_SERVER['HTTP_HOST']))
		{
			initiate_session();
			check_permissions(PERMISSION_ADMIN);
		}

		if (isset($_REQUEST['dry']))
		{
			$this->dryRun = (bool)$_REQUEST['dry'];
		}
		if (isset($_SERVER['argv']))
		{
			foreach ($_SERVER['argv'] as $arg)
			{
				if ($arg == '-dry')
				{
					$this->dryRun = true;
				}
			}
		}
	}

	function emails_task_start()
	{
		$this->vars->last_id = 0;
		$this->vars->fixed = 0;
		$this->vars->left = 0;

		if ($this->dryRun)
		{
			$this->log('DRY RUN - nothing will be written.');
		}
		list($total) = Db::record(get_label('user'), 'SELECT COUNT(*) FROM users WHERE email LIKE \'% %\'');
		$this->log('Accounts with a space in the address: ' . (int)$total . '.');
	}

	function emails_task($items_count)
	{
		// Read the batch out before touching anything.
		$rows = array();
		$query = new DbQuery('SELECT id, email FROM users WHERE id > ? AND email LIKE \'% %\' ORDER BY id LIMIT ' . (int)$items_count, $this->vars->last_id);
		while ($row = $query->next())
		{
			$rows[] = $row;
		}

		$count = 0;
		foreach ($rows as $row)
		{
			list($user_id, $email) = $row;
			$user_id = (int)$user_id;
			$this->vars->last_id = $user_id;
			++$count;

			// Spaces around the address are not a lost "+": they are cut off. " john@gmail.com" with the
			// space made a "+" would be "+john@gmail.com" - another mailbox.
			$fixed = trim($email);
			$trimmed = ($fixed != $email);
			// A lost "+" is inside the part before the @, with something on either side of it:
			// "john mafia@gmail.com", not "john @gmail.com".
			$space = strpos($fixed, ' ');
			$at = strpos($fixed, '@');
			if ($space !== false)
			{
				if (substr_count($fixed, ' ') != 1 || $at === false || $space == 0 || $space >= $at - 1)
				{
					$fixed = NULL;
				}
				else
				{
					$fixed = str_replace(' ', '+', $fixed);
					$trimmed = false;
				}
			}
			if (is_null($fixed) || !is_email($fixed))
			{
				++$this->vars->left;
				$this->log('User ' . $user_id . ': a space that is not a lost "+" - left as it is.');
				continue;
			}

			++$this->vars->fixed;
			if ($this->dryRun)
			{
				$this->log('User ' . $user_id . ': ' . ($trimmed ? 'the spaces around it would be cut off.' : 'the "+" would be given back.'));
				continue;
			}

			$backup = 'UPDATE users SET email = \'' . addslashes($email) . '\' WHERE id = ' . $user_id . ' AND email = \'' . addslashes($fixed) . "';\n";
			if (file_put_contents($this->_backup_file(), $backup, FILE_APPEND | LOCK_EX) === false)
			{
				throw new Exc('Can not write ' . $this->_backup_file());
			}
			// Only if it is still the same address: it may have been changed since the batch was read.
			Db::exec(get_label('user'), 'UPDATE users SET email = ? WHERE id = ? AND email = ?', $fixed, $user_id, $email);
			$this->log('User ' . $user_id . ': ' . ($trimmed ? 'the spaces around it cut off.' : 'the "+" given back.'));
		}
		return $count;
	}

	function emails_task_end()
	{
		$this->log(
			($this->dryRun ? 'Would fix ' : 'Fixed ') . $this->vars->fixed . ' address(es) - the "+" given back, or the spaces around cut off; ' .
			$this->vars->left . ' with a space left as they are.');
	}

	private function _backup_file()
	{
		return __DIR__ . '/logs/fix_plus_emails.backup.sql';
	}
}

$updater = new FixPlusEmails();
$updater->run();

?>
