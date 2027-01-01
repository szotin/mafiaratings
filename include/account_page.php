<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/user.php';
require_once __DIR__ . '/cards.php';

// The settings of the account of the user who is signed in: one page, a tab for each part of it -
//   account.php               - the profile, what the others see: the name, the picture, the city, the clubs;
//   account_login.php         - how they sign in: the email, the password, merging the accounts;
//   account_notifications.php - how the site tells them things: the daily email, Telegram;
//   account_game.php          - the sounds and the music of the game, their own ones, the options of the referee.
// Opened from the menu under the picture in the header (include/page_base.php) and by the button on the
// player's own page. What used to be there - the dialog "My account", the dialog of the password, the
// item of the merge, the pages of the sounds and the music of the menu of the player - is on these tabs now.
//
// The account of another user is not edited here: a manager of their club or an administrator does it in the
// dialog form/account_edit.php, from the lists of the players, without leaving them.
class AccountPageBase extends PageBase
{
	protected $user_id = 0;

	protected function prepare()
	{
		global $_profile;

		parent::prepare();
		check_permissions(PERMISSION_USER);
		$this->user_id = (int)$_profile->user_id;
	}

	protected function show_title()
	{
		global $_profile;

		$menu = array
		(
			new MenuItem('account.php', get_label('Profile'), get_label('What the other players see about you.')),
			new MenuItem('account_login.php', get_label('Sign-in'), get_label('Your email, your password.')),
			new MenuItem('account_notifications.php', get_label('Notifications'), get_label('How the site lets you know: the daily email, Telegram.')),
			new MenuItem('account_game.php', get_label('Game'), get_label('The sounds and the music of the game, and how it goes for you as a referee.')),
		);

		// The settings of whom, in the crumbs: their name leads to their page.
		$h = new EntityHeader(get_label('Settings'), $_profile->user_name, 'user_info.php?id=' . $this->user_id);
		$h->round = true;
		$pic = new Picture(USER_PICTURE);
		$pic->set($this->user_id, $_profile->user_name, $_profile->user_flags, $_profile->user_icon);
		$h->art = card_art($pic, $_profile->user_name);
		$this->show_entity_header($h, $menu);
	}

	// A section of a tab: a heading and the table of its rows - see row().
	protected static function start_section($title = NULL)
	{
		echo '<section class="acc-sec">';
		if (!is_null($title))
		{
			echo '<h2>' . $title . '</h2>';
		}
		echo '<table class="dialog_form acc-form">';
	}

	// $buttons - what saves the section, in a row of its own: under the controls, in line with them.
	protected static function end_section($buttons = '')
	{
		if ($buttons != '')
		{
			echo '<tr><td class="acc-cap"></td><td class="acc-btns">' . $buttons . '</td></tr>';
		}
		echo '</table></section>';
	}

	// A row: what it is, and the control. $for - the id of the control, when the caption is its label.
	protected static function row($caption, $control, $for = NULL)
	{
		echo '<tr><td class="acc-cap">';
		if (!is_null($for))
		{
			echo '<label for="' . $for . '">' . $caption . ':</label>';
		}
		else if ($caption != '')
		{
			echo $caption . ':';
		}
		echo '</td><td>' . $control . '</td></tr>';
	}
}

?>
