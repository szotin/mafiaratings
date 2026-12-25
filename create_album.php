<?php

require_once 'include/page_base.php';
require_once 'include/photo_album.php';
require_once 'include/event.php';
require_once 'include/club.php';

class Page extends PageBase
{
	private $album;
	
	protected function prepare()
	{
		check_permissions(PERMISSION_USER);
		
		$this->album = new PhotoAlbum();
		$this->album->get_data();
		if (isset($_POST['create']))
		{
			redirect_back('album=' . $this->album->create());
		}
		else if (isset($_POST['cancel']))
		{
				redirect_back();
		}
	}
	
	private function show_event_option($row)
	{
		$result = false;
		list ($id, $name, $timestamp, $timezone) = $row;
		echo '<option value="' . $id . '"';
		if ($id == $this->album->event_id)
		{
			$result = true;
			echo ' selected';
		}
		echo '>' . $name . ': ' . format_date($timestamp, $timezone) . '</option>';
		return $result;
	}
	
	protected function show_body()
	{
		global $_profile, $_lang;
	
		echo '<form method="post" name="createForm">';
		echo '<table class="bordered" width="100%">';
		echo '<tr><td width="80"><label for="form-name">'.get_label('Album name').':</label></td><td><input id="form-name" name="name" value="' . htmlspecialchars($this->album->name, ENT_QUOTES) . '" size="50"></td></tr>';
		
		echo '<tr><td><label for="form-club">' . get_label('Club') . ':</label></td><td>';
		echo '<select id="form-club" name="club" onChange="document.createForm.submit()">';
		foreach($_profile->clubs as $club)
		{
			show_option($club->id, (int)$this->album->club_id, $club->name);
		}
		echo '</select>';
		echo '</td></tr>';
		
		$event_found = false;
		echo '<tr><td><label for="form-event">'.get_label('Event').':</label></td><td>';
		$query = new DbQuery(
			'SELECT e.id, ne.name, e.start_time, c.timezone FROM events e' .
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
				' JOIN addresses a ON e.address_id = a.id' .
				' JOIN cities c ON a.city_id = c.id' .
				' WHERE e.club_id = ? AND e.start_time <= UNIX_TIMESTAMP() AND (e.flags & ' . EVENT_FLAG_CANCELED . ') = 0' .
				' ORDER BY e.start_time DESC LIMIT 50',
			$this->album->club_id);
		echo '<select id="form-event" name="event" onChange="onSelectEvent()">';
		echo '<option value="-1"></option>';
		while ($row = $query->next())
		{
			if ($this->show_event_option($row))
			{
				$event_found = true;
			}
		}
		if (!$event_found && $this->album->event_id != NULL)
		{
			$query = new DbQuery(
				'SELECT e.id, ne.name, e.start_time, c.timezone FROM events e' .
				' JOIN names ne ON ne.id = e.name_id AND (ne.langs & '.$_lang.') <> 0' .
				' JOIN addresses a ON e.address_id = a.id' .
				' JOIN cities c ON a.city_id = c.id' .
				' WHERE e.id = ? AND e.club_id = ?', $this->album->event_id, $this->album->club_id);
			while ($row = $query->next())
			{
				$this->show_event_option($row);
			}
		}
		echo '</select></td></tr>';
		
		$for_options = array(get_label('Everyone'), $this->album->club_name, get_label('Me and [0] managers', $this->album->club_name), get_label('Me only'));
		
		echo '<tr><td><label for="form-viewers">'.get_label('Who can view').':</label></td><td><select id="form-viewers" name="viewers" onChange="document.createForm.submit()">';
		for ($i = 0; $i < 4; ++$i)
		{
			show_option($i, (int)$this->album->viewers, $for_options[$i]);
		}
		echo '</select></td></tr>';
		
		echo '<tr><td><label for="form-adders">'.get_label('Who can add photos').':</label></td><td><select id="form-adders" name="adders">';
		for ($i = $this->album->viewers; $i < 4; ++$i)
		{
			show_option($i, (int)$this->album->adders, $for_options[$i]);
		}
		echo '</select></td></tr>';
		
		echo '</table>';
		echo '<p><input type="submit" class="btn norm" value="'.get_label('Create [0]', get_label('album')).'" name="create"><input type="submit" class="btn norm" value="'.get_label('Cancel').'" name="cancel"></p>';
		echo '</form>';
	}
}

$page = new Page();
$page->run(get_label('New photo album'));

?>

<script>
<!--

	function onSelectEvent()
	{
		var eventSelect = document.createForm.event;
		var nameInput = document.createForm.name;
		var index = eventSelect.selectedIndex;
		nameInput.value = eventSelect.options[index].text;
	}
	onSelectEvent();
//-->
</script>
