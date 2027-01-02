<?php

require_once '../include/session.php';
require_once '../include/game.php';
require_once '../include/music.php';

initiate_session();

function show_check_line($id, $checked, $text)
{
	echo '<label class="check-line"><input type="checkbox" id="' . $id . '"' . ($checked ? ' checked' : '') . '><span>' . $text . '</span></label>';
}

// A volume from $min percent to 100, with how much it is beside it. The value is a share of the full volume (0.05 -
// 1); the one kept on the device is put in by musicSettingsShow() / voiceSettingsShow(), and the words beside it
// follow the slider - see showVolume() below.
function show_volume_slider($id, $min)
{
	echo '<span class="vol-line"><input type="range" class="vol-range" id="' . $id . '" min="' . ($min / 100) . '" max="1" step="0.05" value="1" oninput="showVolume(this)"><span class="vol-val" id="' . $id . '-val"></span></span>';
}

try
{
	if ($_profile == NULL)
	{
		throw new FatalExc(get_label('No permissions'));
	}
	if (isset($_REQUEST['club_id']))
	{
		$club_id = (int)$_REQUEST['club_id'];
	}
	else
	{
		$club_id = $_profile->user_club_id;
	}
	
	$club_prompt_sound = GAME_DEFAULT_PROMPT_SOUND;
	$club_end_sound = GAME_DEFAULT_END_SOUND;
	if (!is_null($club_id) && $club_id > 0)
	{
		list($ps, $es) = Db::record(get_label('club'), 'SELECT prompt_sound_id, end_sound_id FROM clubs WHERE id = ?', $club_id);
		if (!is_null($ps))
		{
			$club_prompt_sound = $ps;
		}
		if (!is_null($es))
		{
			$club_end_sound = $es;
		}
	}
	
	$club_prompt_sound_name = '';
	$club_end_sound_name = '';
	$sounds = array();
	if (!is_null($club_id) && $club_id > 0)
	{
		$query = new DbQuery('SELECT id, name FROM sounds WHERE club_id = ? OR (club_id IS NULL AND user_id IS NULL) ORDER BY name', $club_id);
	}
	else
	{
		$query = new DbQuery('SELECT id, name FROM sounds WHERE club_id IS NULL AND user_id IS NULL ORDER BY name');
	}
	while ($row = $query->next())
	{
		$sounds[] = $row;
		if ($row[0] == $club_prompt_sound)
		{
			$club_prompt_sound_name = '(' . $row[1] . ')';
		}
		if ($row[0] == $club_end_sound)
		{
			$club_end_sound_name = '(' . $row[1] . ')';
		}
	}
	
	$prompt_sound = 0;
	$end_sound = 0;
	$flags = 0;
	$music_collection = 0;
	$query = new DbQuery('SELECT prompt_sound_id, end_sound_id, flags, music_collection_id FROM game_settings WHERE user_id = ?', $_profile->user_id);
	if ($row = $query->next())
	{
		list($prompt_sound, $end_sound, $flags, $music_collection) = $row;
		$prompt_sound = (int)$prompt_sound;
		$end_sound = (int)$end_sound;
		$flags = (int)$flags;
		$music_collection = (int)$music_collection;
	}
		
	echo '<table class="dialog_form" width="100%">';
	
	echo '<tr><td><label for="form-prompt-sound">'.get_label('10 sec prompt sound').':</label></td><td><table class="transp" width="100%"><tr>';
	echo '<td width="32"><button class="icon snd-play" onclick="playPSound()" title="' . get_label('Play sound') . '">' . PageBase::icon('play') . '</button></td>';
	echo '<td><select id="form-prompt-sound">';
	show_option(GAME_NO_SOUND, $prompt_sound, '');
	show_option(0, $prompt_sound, get_label('default [0]', $club_prompt_sound_name));
	foreach ($sounds as $row)
	{
		list ($id, $name) = $row;
		show_option((int)$id, $prompt_sound, $name);
	}
	echo '</select></td></tr></table></td></tr>';
	
	echo '<tr><td><label for="form-end-sound">'.get_label('End of speech sound').':</label></td><td><table class="transp" width="100%"><tr>';
	echo '<td width="32"><button class="icon snd-play" onclick="playESound()" title="' . get_label('Play sound') . '">' . PageBase::icon('play') . '</button></td>';
	echo '<td><select id="form-end-sound">';
	show_option(GAME_NO_SOUND, $end_sound, '');
	show_option(0, $end_sound, get_label('default [0]', $club_end_sound_name));
	foreach ($sounds as $row)
	{
		list ($id, $name) = $row;
		show_option((int)$id, $end_sound, $name);
	}
	echo '</select></td></tr></table></td></tr>';
	// How loud the two sounds are: on this device, on the page of the game only - see sndVolume() in js/src/game-ui.js.
	echo '<tr class="form-sound-volume grp"><td><label for="form-sound-volume">' . get_label('Volume of the sounds') . ':</label></td><td>';
	show_volume_slider('form-sound-volume', 5);
	echo '</td></tr>';

	// The music of the night: the collections of the one logged in, then the common ones - see include/music.php.
	// Which one is kept in the account; how loud, on this device (see musicSettingsShow() in js/src/game-music.js).
	echo '<tr><td><label for="form-music">' . get_label('Music at night') . ':</label></td><td><select id="form-music">';
	show_option(0, $music_collection, get_label('No music'));
	$group = NULL;
	foreach (music_collections_for($_profile->user_id) as $c)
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
	echo '</select></td></tr>';
	// Checked is what the game has always done, which is the flag not being set - see GAME_SETTINGS_MUSIC_BY_HAND.
	// The rows that go on a group - the music, the voice - have no line over them (tr.grp in site.css).
	echo '<tr class="form-music-on grp"><td></td><td>';
	show_check_line('form-music-auto', ($flags & GAME_SETTINGS_MUSIC_BY_HAND) == 0, get_label('turn the music on by itself at night and in a pause'));
	echo '</td></tr>';
	echo '<tr class="form-music-volume form-music-on grp"><td><label for="form-music-volume">' . get_label('Volume of the music') . ':</label></td><td>';
	show_volume_slider('form-music-volume', 5);
	echo '</td></tr>';

	// The voice of the game. Kept on this device, not in the account: which voices there are depends on the
	// device. What is checked and picked is put in by voiceSettingsShow() - see js/src/game-voice.js.
	echo '<tr class="form-voice"><td colspan="2">';
	show_check_line('form-voice-on', false, get_label('say aloud what the referee says'));
	echo '</td></tr>';
	echo '<tr class="form-voice grp"><td><label for="form-voice">'.get_label('Voice').':</label></td><td><table class="transp" width="100%"><tr>';
	echo '<td width="32"><button class="icon snd-play" onclick="voiceTry()" title="' . get_label('Listen') . '">' . PageBase::icon('play') . '</button></td>';
	echo '<td><select id="form-voice"></select></td></tr></table></td></tr>';
	echo '<tr class="form-voice grp" id="form-voice-none"><td colspan="2"><p>' . get_label('This device has no voice for the language of the game. The browser will speak with whatever voice it has, or say nothing.') . '</p></td></tr>';
	echo '<tr class="form-voice grp"><td><label for="form-voice-rate">'.get_label('Speed of the voice').':</label></td><td><select id="form-voice-rate">';
	foreach (array(80, 90, 100, 110, 125) as $percent)
	{
		echo '<option value="' . ($percent / 100) . '">' . $percent . '%</option>';
	}
	echo '</select></td></tr>';
	echo '<tr class="form-voice grp"><td><label for="form-voice-volume">' . get_label('Volume of the voice') . ':</label></td><td>';
	show_volume_slider('form-voice-volume', 10);
	echo '</td></tr>';

	// One checkbox to a line, its words wrapping under themselves rather than under the box -
	// see label.check-line in site.css.
	echo '<tr><td colspan="2">';
	show_check_line('form-start-timer', ($flags & GAME_SETTINGS_START_TIMER) != 0, get_label('start timer automaticaly'));
	show_check_line('form-change-roles', ($flags & GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT) != 0, get_label('roles can be changed during arrangement'));
	show_check_line('form-no-blink', ($flags & GAME_SETTINGS_NO_BLINKING) != 0, get_label('timer is not blinking in the end'));
	show_check_line('form-rand-seating', ($flags & GAME_SETTINGS_RANDOMIZE_SEATING) != 0, get_label('ability to randomize seating before the game'));
	// Said the way it works rather than the way it is stored: checked is the old behaviour,
	// which is the flag not being set. See GAME_SETTINGS_SINGLE_VOTE_DAY0.
	show_check_line('form-votes-day0', ($flags & GAME_SETTINGS_SINGLE_VOTE_DAY0) == 0, get_label('in the voting of day 0, the first vote also marks the next four players'));
	echo '</td></tr>';

	// The same settings, with the user's own sounds and music to add, on the tab Game of the settings of the account -
	// in another tab, not to leave the game.
	echo '<tr><td colspan="2"><a href="account_game.php" target="_blank">' . get_label('All settings: your sounds and music') . '</a></td></tr>';

	echo '</table>';
	echo '<audio id="snd" preload></audio>';
	
?>
	<script>
	function playSound(id)
	{
		if (id != <?php echo GAME_NO_SOUND; ?>)
		{
			var time = new Date();
			var url = "<?php echo SOUNDS_DIR; ?>" + id + ".mp3?" + time.getTime();
			// As loud as it will be in the game: the volume picked here times that of the whole game. On the page of
			// the game it is played the way the timer plays it, through Web Audio - an iPad turns nothing else down.
			var volume = 1;
			if (typeof uiVolume == "function")
			{
				volume = parseFloat($('#form-sound-volume').val()) * uiVolume();
			}
			if (typeof sndTry == "function" && sndTry(url, volume))
			{
				return;
			}
			var sound = document.getElementById('snd').cloneNode(true);
			sound.src = url;
			sound.volume = volume;
			sound.play();
		}
	}
	
	function playPSound()
	{
		let id = $("#form-prompt-sound").val();
		if (id <= 0)
			id = <?php echo $club_prompt_sound; ?>;
		playSound(id);
	}
	
	function playESound()
	{
		let id = $("#form-end-sound").val();
		if (id <= 0)
			id = <?php echo $club_end_sound; ?>;
		playSound(id);
	}
	
	// Only on the page of the game, which has the voice - and only in a browser that can speak.
	if (typeof voiceSettingsShow != "function" || !voiceSettingsShow())
	{
		$('.form-voice').hide();
	}

	// How much a volume slider is, beside it. The music is heard at it at once, if it is playing - and at the volume
	// kept again when the dialog is closed: the one picked, after Ok, or the one before it.
	function showVolume(input)
	{
		$('#' + input.id + '-val').text(Math.round(parseFloat(input.value) * 100) + '%');
		if (input.id == 'form-music-volume' && typeof musicVolumeTry == "function")
		{
			musicVolumeTry(parseFloat(input.value));
		}
	}

	// What is said of the music is there only when there is music. How loud it is: on the page of the game only,
	// where it plays.
	var musicVolumeShown = (typeof musicSettingsShow == "function" && musicSettingsShow());
	if (musicVolumeShown)
	{
		setTimeout(function()
		{
			$('#form-music-volume').closest('.ui-dialog-content').on('dialogclose', function() { musicVolumeTry(); });
		}, 0);
	}
	// How loud the sounds are: on the page of the game only, where they are played.
	if (typeof sndVolume == "function")
	{
		$('#form-sound-volume').val(String(sndVolume()));
	}
	else
	{
		$('.form-sound-volume').hide();
	}
	$('.vol-range').each(function() { $('#' + this.id + '-val').text(Math.round(parseFloat(this.value) * 100) + '%'); });
	function showMusicRows()
	{
		$('.form-music-on').toggle($('#form-music').val() != '0');
		if (!musicVolumeShown)
		{
			$('.form-music-volume').hide();
		}
	}
	$('#form-music').change(showMusicRows);
	showMusicRows();

	function commit(onSuccess)
	{
		// Kept here, from the touch on Ok itself: Safari speaks only after a touch.
		if (typeof voiceSettingsSave == "function")
		{
			voiceSettingsSave();
		}
		if (typeof musicSettingsSave == "function")
		{
			musicSettingsSave();
		}
		if (typeof sndSetVolume == "function")
		{
			sndSetVolume(parseFloat($('#form-sound-volume').val()));
		}

		let flags = 0;
		if ($("#form-start-timer").attr('checked'))
			flags |= <?php echo GAME_SETTINGS_START_TIMER; ?>;
		if ($("#form-change-roles").attr('checked'))
			flags |= <?php echo GAME_SETTINGS_CHANGE_ROLES_IN_ARRANGEMENT; ?>;
		if ($("#form-no-blink").attr('checked'))
			flags |= <?php echo GAME_SETTINGS_NO_BLINKING; ?>;
		if ($("#form-rand-seating").attr('checked'))
			flags |= <?php echo GAME_SETTINGS_RANDOMIZE_SEATING; ?>;
		if (!$("#form-votes-day0").attr('checked'))
			flags |= <?php echo GAME_SETTINGS_SINGLE_VOTE_DAY0; ?>;
		if (!$("#form-music-auto").attr('checked'))
		{
			flags |= <?php echo GAME_SETTINGS_MUSIC_BY_HAND; ?>;
		}

		let request =
		{
			op: 'settings'
			, prompt_sound_id: $("#form-prompt-sound").val()
			, end_sound_id: $("#form-end-sound").val()
			, music_collection_id: $("#form-music").val()
			, flags: flags
		};
		json.post("api/ops/game.php", request, onSuccess);
	}
	</script>
<?php
	echo '<ok>';
}
catch (Exception $e)
{
	Exc::log($e);
	echo '<error=' . $e->getMessage() . '>';
}

?>