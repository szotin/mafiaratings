<?php

require_once 'include/account_page.php';
require_once 'include/game.php';
require_once 'include/music.php';

// The tab Game of the settings of the account (include/account_page.php): how the game goes for the user as a referee -
// the sounds of the speeches, the music at night, the options of the game (game_settings, api/ops/game.php, settings) -
// and their own sounds and music to choose from. The same settings as in the game (form/game_settings.php), which keeps
// there only what belongs to the device: how loud the music is and the voice.
//
// It took the place of user_sounds.php and user_music.php, the pages "Game sounds" and "Music" of the menu of the
// player's own page: the music was uploaded there and chosen only in the game.
class Page extends AccountPageBase
{
	private $sounds = array();
	private $own_sounds = array();
	private $prompt_sound = 0;
	private $end_sound = 0;
	private $flags = 0;
	private $music_collection = 0;

	protected function prepare()
	{
		global $_profile;

		parent::prepare();

		// What can be chosen: the user's own sounds, those of their main club - as in the game -, and the common ones.
		$club_id = is_null($_profile->user_club_id) ? 0 : (int)$_profile->user_club_id;
		$query = new DbQuery('SELECT id, name, user_id FROM sounds WHERE user_id = ? OR club_id = ? OR (club_id IS NULL AND user_id IS NULL) ORDER BY name', $this->user_id, $club_id);
		while ($row = $query->next())
		{
			$this->sounds[] = $row;
			if ((int)$row[2] == $this->user_id)
			{
				$this->own_sounds[] = $row;
			}
		}

		$query = new DbQuery('SELECT prompt_sound_id, end_sound_id, flags, music_collection_id FROM game_settings WHERE user_id = ?', $this->user_id);
		if ($row = $query->next())
		{
			list($this->prompt_sound, $this->end_sound, $this->flags, $this->music_collection) = $row;
			$this->prompt_sound = (int)$this->prompt_sound;
			$this->end_sound = (int)$this->end_sound;
			$this->flags = (int)$this->flags;
			$this->music_collection = (int)$this->music_collection;
		}
	}

	private function sound_select($id, $selected)
	{
		$html = '<div class="acc-snd"><button class="icon" onclick="playSelected(\'' . $id . '\')" title="' . get_label('Play sound') . '">' . PageBase::icon('play') . '</button>';
		$html .= '<select id="' . $id . '">';
		$html .= PageBase::capture(function() use ($selected)
		{
			show_option(GAME_NO_SOUND, $selected, '');
			show_option(0, $selected, get_label('[use club sound]'));
			foreach ($this->sounds as $row)
			{
				show_option((int)$row[0], $selected, $row[1]);
			}
		});
		return $html . '</select></div>';
	}

	private static function check_line($id, $checked, $text)
	{
		return '<label class="check-line"><input type="checkbox" id="' . $id . '"' . ($checked ? ' checked' : '') . '><span>' . $text . '</span></label>';
	}

	protected function show_body()
	{
		AccountPageBase::start_section(get_label('In the game'));
		AccountPageBase::row(get_label('10 sec prompt sound'), $this->sound_select('form-prompt-sound', $this->prompt_sound), 'form-prompt-sound');
		AccountPageBase::row(get_label('End of speech sound'), $this->sound_select('form-end-sound', $this->end_sound), 'form-end-sound');

		$music_collection = $this->music_collection;
		$user_id = $this->user_id;
		AccountPageBase::row(get_label('Music at night'), PageBase::capture(function() use ($music_collection, $user_id)
		{
			echo '<select id="form-music">';
			show_option(0, $music_collection, get_label('No music'));
			$group = NULL;
			foreach (music_collections_for($user_id) as $c)
			{
				list ($id, $name, $is_common) = $c;
				if ($group !== $is_common)
				{
					if (!is_null($group))
					{
						echo '</optgroup>';
					}
					$group = $is_common;
					echo '<optgroup label="' . ($is_common ? get_label('Common music') : get_label('My music')) . '">';
				}
				show_option($id, $music_collection, $name);
			}
			if (!is_null($group))
			{
				echo '</optgroup>';
			}
			echo '</select>';
		}), 'form-music');

		// As in the game: checked is what the flag does, except the votes of day 0 and the music, where it is the old way -
		// the flag not set.
		$flags = $this->flags;
		AccountPageBase::row('', Page::check_line('form-music-auto', ($flags & GAME_SETTINGS_MUSIC_BY_HAND) == 0, get_label('turn the music on by itself at night and in a pause')));
		AccountPageBase::row('',
			Page::check_line('form-start-timer', ($flags & GAME_SETTINGS_START_TIMER) != 0, get_label('start timer automaticaly')) .
			Page::check_line('form-change-roles', ($flags & GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT) != 0, get_label('roles can be changed during arrangement')) .
			Page::check_line('form-no-blink', ($flags & GAME_SETTINGS_NO_BLINKING) != 0, get_label('timer is not blinking in the end')) .
			Page::check_line('form-rand-seating', ($flags & GAME_SETTINGS_RANDOMIZE_SEATING) != 0, get_label('ability to randomize seating before the game')) .
			Page::check_line('form-votes-day0', ($flags & GAME_SETTINGS_SINGLE_VOTE_DAY0) == 0, get_label('in the voting of day 0, the first vote also marks the next four players')));
		AccountPageBase::row('', '<span class="acc-note">' . get_label('How loud the music is and the voice are set in the settings of the game on each device: they depend on it.') . '</span>');
		AccountPageBase::end_section('<button onclick="saveGame()">' . get_label('Save') . '</button>');

		// The user's own sounds: added, renamed and deleted by the dialogs of the sounds (mr.createSound() and the others).
		echo '<section class="acc-sec"><h2>' . get_label('My sounds') . '</h2>';
		echo '<audio id="snd" preload></audio>';
		echo '<table class="bordered" width="100%">';
		echo '<tr class="darker"><th width="110">';
		echo '<button class="icon" onclick="mr.createSound(undefined, ' . $this->user_id . ')" title="' . get_label('Create [0]', get_label('sound')) . '">' . PageBase::icon('plus') . '</button></th>';
		echo '<th align="left">' . get_label('Name') . '</th></tr>';
		foreach ($this->own_sounds as $row)
		{
			list ($id, $name) = $row;
			echo '<tr class="light"><td>';
			echo '<button class="icon" onclick="playSound(' . (int)$id . ')" title="' . get_label('Play sound') . '">' . PageBase::icon('play') . '</button>';
			echo '<button class="icon" onclick="mr.editSound(' . (int)$id . ')" title="' . get_label('Edit [0]', get_label('sound')) . '">' . PageBase::icon('edit') . '</button>';
			echo '<button class="icon" onclick="mr.deleteSound(' . (int)$id . ', \'' . get_label('Are you sure you want to delete the sound?') . '\')" title="' . get_label('Delete [0]', get_label('sound')) . '">' . PageBase::icon('trash') . '</button>';
			echo '</td><td>' . $name . '</td></tr>';
		}
		echo '</table></section>';

		// The user's own collections of music - see include/music.php and js/src/music.js. Only a referee of a club uploads
		// music (music_may_add()); the others do not see the section at all, unless they have music left from before.
		list ($own_collections) = Db::record(get_label('music collection'), 'SELECT count(*) FROM music_collections WHERE user_id = ?', $this->user_id);
		if (music_may_add() || $own_collections > 0)
		{
			echo '<section class="acc-sec acc-wide"><h2>' . get_label('My music') . '</h2>';
			show_music_collections($this->user_id);
			echo '</section>';
		}
	}

	protected function add_headers()
	{
		parent::add_headers();
		echo '<script src="' . versioned_asset('js/music.js') . '"></script>';
	}

	protected function js()
	{
		parent::js();
		echo music_js_settings();
?>
		function playSound(id)
		{
			if (id == <?php echo GAME_NO_SOUND; ?>)
			{
				return;
			}
			var sound = document.getElementById('snd').cloneNode(true);
			sound.src = "<?php echo SOUNDS_DIR; ?>" + id + ".mp3?" + new Date().getTime();
			sound.play();
		}

		function playSelected(selectId)
		{
			playSound($("#" + selectId).val());
		}

		function saveGame()
		{
			var flags = 0;
			if ($("#form-start-timer").prop('checked')) flags |= <?php echo GAME_SETTINGS_START_TIMER; ?>;
			if ($("#form-change-roles").prop('checked')) flags |= <?php echo GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT; ?>;
			if ($("#form-no-blink").prop('checked')) flags |= <?php echo GAME_SETTINGS_NO_BLINKING; ?>;
			if ($("#form-rand-seating").prop('checked')) flags |= <?php echo GAME_SETTINGS_RANDOMIZE_SEATING; ?>;
			if (!$("#form-votes-day0").prop('checked')) flags |= <?php echo GAME_SETTINGS_SINGLE_VOTE_DAY0; ?>;
			if (!$("#form-music-auto").prop('checked')) flags |= <?php echo GAME_SETTINGS_MUSIC_BY_HAND; ?>;
			json.post("api/ops/game.php",
			{
				op: 'settings'
				, prompt_sound_id: $("#form-prompt-sound").val()
				, end_sound_id: $("#form-end-sound").val()
				, music_collection_id: $("#form-music").val()
				, flags: flags
			}, refr);
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Game'));

?>
