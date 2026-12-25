<?php

require_once __DIR__ . '/page_base.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/club.php';
require_once __DIR__ . '/image.php';
require_once __DIR__ . '/geo.php';

function addr_label($addr, $addr_city, $addr_country)
{
	if ($addr == '')
	{
		return $addr_city . ', ' . $addr_country;
	}
	return $addr . ', ' . $addr_city . ', ' . $addr_country;
}

// The default address of a club - the one the forms of a new event and of a new tournament offer first - or 0
// when it has none. One marked as not used is never it: closing an address clears it, but this does not rely
// on that.
function club_default_address_id($club_id)
{
	$query = new DbQuery(
		'SELECT a.id FROM clubs c JOIN addresses a ON a.id = c.address_id' .
		' WHERE c.id = ? AND a.club_id = c.id AND (a.flags & ' . ADDRESS_FLAG_NOT_USED . ') = 0', $club_id);
	if ($row = $query->next())
	{
		return (int)$row[0];
	}
	return 0;
}

// Whoever looks after the addresses of the club chooses its default one - the same people the operations of
// api/ops/address.php let in.
function can_set_club_default_address($club_id)
{
	return is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $club_id);
}

// Makes an address of the club its default one; 0 or less for none. The caller checks the permissions and runs
// it inside a transaction.
function set_club_default_address($club_id, $address_id)
{
	$address_id = (int)$address_id;
	if ($address_id > 0)
	{
		list($addr_club_id, $addr_flags) = Db::record(get_label('address'), 'SELECT club_id, flags FROM addresses WHERE id = ?', $address_id);
		if ((int)$addr_club_id != $club_id)
		{
			throw new Exc(get_label('The address does not belong to the club.'));
		}
		if (($addr_flags & ADDRESS_FLAG_NOT_USED) != 0)
		{
			throw new Exc(get_label('An address that is not used can not be the default one.'));
		}
	}
	else
	{
		$address_id = NULL;
	}

	Db::exec(get_label('club'), 'UPDATE clubs SET address_id = ? WHERE id = ?', $address_id, $club_id);
	if (Db::affected_rows() > 0)
	{
		$log_details = new stdClass();
		$log_details->address_id = $address_id;
		db_log(LOG_OBJECT_CLUB, 'changed', $log_details, $club_id, $club_id);
	}
}

// The checkbox under the address of the forms of a new event and of a new tournament that makes the address
// chosen the default one of the club. Nothing for those who can not. addressClick() of the form hides it while
// the address chosen is the default one already.
function show_default_address_checkbox($club_id)
{
	if (can_set_club_default_address($club_id))
	{
		echo '<div id="form-default_addr_div"><label><input type="checkbox" id="form-default_addr"> ' . get_label('make it the default address of the club') . '</label></div>';
	}
}

function load_map_info($addr_id, $picture_dir = NULL)
{
	list($address, $club_id, $old_flags, $old_icon, $old_map_url, $old_lat, $old_lon, $city_id, $city_name, $country_name, $city_lat, $city_lon) = Db::record(
		get_label('address'),
		'SELECT a.address, a.club_id, a.flags, a.icon, a.map_url, a.lat, a.lon, a.city_id, ni.name, no.name, i.lat, i.lon FROM addresses a' .
		' JOIN cities i ON i.id = a.city_id' .
		' JOIN countries o ON o.id = i.country_id' . 
		' JOIN names ni ON ni.id = i.name_id AND (ni.langs & ' . LANG_ENGLISH . ') <> 0 ' .
		' JOIN names no ON no.id = o.name_id AND (no.langs & ' . LANG_ENGLISH . ') <> 0 ' .
		' WHERE a.id = ?', 
		$addr_id);
	$address = str_replace(' ', '+', $address . ',' . $city_name . ',' . $country_name);
	//echo $address . '<br>';

	// Without a key - a testing server, whose include/api_keys.php has none - nothing is sent to
	// Google at all: it would refuse both the place and the picture. The address stays where its city
	// is, keeps the picture it has, and whoever made it is told why.
	$warning = NULL;
	$no_key = (GOOGLE_API_KEY == '');
	$coord = new stdClass();
	$coord->lat = $city_lat;
	$coord->lng = $city_lon;
	if ($no_key)
	{
		$warning = get_label('The address is saved, but it is not tied to the map: the key of Google Maps is not set on this server.');
	}
	else
	{
		try
		{
			$coord = get_address_coordinates($address);
		}
		catch (Throwable $ex)
		{
			// Not found: it stays where its city is.
		}
	}
	$map_url = get_address_url($address, $coord);
	
	$flags = $old_flags;
	$icon = is_null($old_icon) ? NULL : (int)$old_icon;
	// A picture asked for and refused is told in words of our own rather than as a warning of PHP in
	// the middle of the response.
	if (!is_null($picture_dir) && !$no_key)
	{
		$image_url = get_address_image_url($address, TNAIL_WIDTH, TNAIL_HEIGHT, $coord);
		$image = @file_get_contents($image_url);
		if ($image === false)
		{
			return get_label('Failed to get map image from google maps');
		}

		// The map goes into a free slot of the address's set rather than over the picture that is
		// there, so that the browser is given a name it has not seen and shows the new map at once.
		// The map that was there is thrown away afterwards - a picture somebody uploaded is not,
		// which is the whole of what ADDRESS_FLAG_GENERATED is for. With all the slots taken the map
		// has nowhere to go but over the one that is current.
		//	'../../'
		// $dir = $root_dir . ADDRESS_PICS_DIR; // this function is called from api/ops only. Make it a param if it is not so.
		$old_map = (($old_flags & ADDRESS_FLAG_GENERATED) != 0) ? $icon : NULL;
		$icon = free_icon_slot($picture_dir, $addr_id);
		if ($icon < 0)
		{
			$icon = is_null($old_icon) ? 0 : (int)$old_icon;
			$old_map = NULL;
		}
		if (file_put_contents($picture_dir . icon_filename($addr_id, $icon), $image) === false)
		{
			return get_label('Failed to get map image from google maps');
		}

		build_pic_tnail($picture_dir, $addr_id, $icon);
		if (!is_null($old_map) && $old_map != $icon)
		{
			delete_icon($picture_dir, $addr_id, $old_map);
		}

		$flags |= ADDRESS_FLAG_GENERATED;
	}

	Db::exec(get_label('address'), 'UPDATE addresses SET map_url = ?, flags = ?, icon = ?, lat = ?, lon = ? WHERE id = ?', $map_url, $flags, $icon, $coord->lat, $coord->lng, $addr_id);
	if (Db::affected_rows() > 0)
	{
		$log_details = new stdClass();
		if ($map_url != $old_map_url)
		{
			$log_details->map_url = $map_url;
		}
		if ($flags != $old_flags)
		{
			$log_details->flags = $flags;
		}
		if ($icon !== (is_null($old_icon) ? NULL : (int)$old_icon))
		{
			$log_details->icon = $icon;
		}
		if (abs($old_lat - $coord->lat) > 0.001)
		{
			$log_details->lat = $coord->lat;
		}
		if (abs($old_lon - $coord->lng) > 0.001)
		{
			$log_details->lon = $coord->lng;
		}
		db_log(LOG_OBJECT_ADDRESS, 'generated', $log_details, $addr_id, $club_id);
	}
	return $warning;
}

function show_address_buttons($id, $name, $flags, $club_id)
{
	if (($flags & ADDRESS_FLAG_NOT_USED) != 0)
	{
		echo '<button class="icon" onclick="mr.restoreAddr(' . $id . ')" title="' . get_label('Mark [0] as used', $name) . '">' . PageBase::icon('restore') . '</button>';
		$no_buttons = false;
	}
	else 
	{
		echo '<button class="icon" onclick="mr.editAddr(' . $id . ')" title="' . get_label('Edit [0]', $name) . '">' . PageBase::icon('edit') . '</button>';
		echo '<button class="icon" onclick="mr.genAddr(' . $id . ')" title="' . get_label('Locate [0] in google maps and generate map image.', $name) . '">' . PageBase::icon('map') . '</button>';
		echo '<button class="icon" onclick="mr.closeAddr(' . $id . ')" title="' . get_label('Mark [0] as not used', $name) . '">' . PageBase::icon('trash') . '</button>';
		$no_buttons = false;
	}
}

// Not used right now, but we keep the code in case it will be needed in the future
// Requests and shows a map directly from google.
/*$_address_script = 'showAddressMap()';

function show_address_script($address)
{
?>
    <script src="//maps.google.com/maps?file=api&amp;v=3.x&amp;key=AIzaSyDVDj1_g_SQjSvWpCe9DQSyOi5PaypPOl4" type="text/javascript"></script>
    <script type="text/javascript">

    function showAddressMap()
	{
		var map = new GMap2(document.getElementById("map_canvas"));
		var geocoder = new GClientGeocoder();

		geocoder.getLatLng(
			"<?php echo $address; ?>",
			function(point)
			{
				if (point)
				{
					map.setCenter(point, 13);
					var marker = new GMarker(point);
					map.addOverlay(marker);
				}
			});
	}
    </script>
<?php
}

function show_address_map($width, $height)
{
	echo '<div id="map_canvas" style="width: ' . $width . 'px; height: ' . $height . 'px"></div>';
}*/

class AddressPageBase extends PageBase
{
	protected $id;
	protected $name;
	protected $address;
	protected $url;
	protected $flags;
	protected $club_id;
	protected $club_name;
	protected $club_langs;
	protected $scoring_id;
	protected $city_id;
	protected $city_name;
	protected $timezone;
	protected $country_id;
	protected $country_name;
	protected $is_manager;
	
	protected function prepare()
	{
		global $_lang, $_profile;
	
		if (!isset($_REQUEST['id']))
		{
			throw new FatalExc(get_label('Unknown [0]', get_label('club')));
		}
		$this->id = $_REQUEST['id'];

		list ($this->name, $this->address, $this->url, $this->flags, $this->icon, $this->club_id, $this->club_name, $this->club_langs, $this->scoring_id, $this->club_flags, $this->club_icon, $this->city_id, $this->city_name, $this->timezone, $this->country_id, $this->country_name) = 
			Db::record(
				get_label('address'),
				'SELECT na.name, a.address, a.map_url, a.flags, a.icon, a.club_id, nc.name, c.langs, c.scoring_id, c.flags, c.icon, a.city_id, nct.name, ct.timezone, ct.country_id, ncr.name FROM addresses a' .
				' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' JOIN clubs c ON c.id = a.club_id' .
				' JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0' .
				' JOIN cities ct ON ct.id = a.city_id' .
				' JOIN countries cr ON cr.id = ct.country_id' .
				' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0' .
				' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & '.$_lang.') <> 0' .
				' WHERE a.id = ?', $this->id);
				
		$this->is_manager = is_permitted(PERMISSION_CLUB_MANAGER | PERMISSION_CLUB_REFEREE, $this->club_id);
	}

	protected function show_title()
	{
		$menu = array
		(
			new MenuItem('address_info.php?id=' . $this->id, get_label('Address'), get_label('[0] information', $this->name))
			, new MenuItem('address_tournaments.php?id=' . $this->id, get_label('Tournaments'), get_label('[0] tournaments history', $this->name))
			, new MenuItem('address_events.php?id=' . $this->id, get_label('Events'), get_label('[0] events history', $this->name))
			, new MenuItem('address_broadcasts.php?id=' . $this->id, get_label('Broadcasts'), get_label('[0] broadcasts', $this->name))
			, new MenuItem('address_games.php?id=' . $this->id, get_label('Games'), get_label('Games list at [0]', $this->name))
			, new MenuItem('#stats', get_label('Stats'), NULL, array
			(
				new MenuItem('address_stats.php?id=' . $this->id, get_label('General~stats'), get_label('General statistics. How many games played, mafia winning percentage, how many players, etc.', PRODUCT_NAME))
				, new MenuItem('address_town_wins.php?id=' . $this->id, get_label('Town wins'), get_label('How often the town wins after a broken round 0, a miss, a self-shot, a sheriff shot the first night and more, against how often it wins at all.'))
				, new MenuItem('address_by_numbers.php?id=' . $this->id, get_label('By numbers'), get_label('Statistics by table numbers. What is the most winning number, or what number is shot more often.'))
				, new MenuItem('address_nominations.php?id=' . $this->id, get_label('Nomination winners'), get_label('Custom nomination winners. For example who had most warnings, or who was checked by sheriff most often.'))
				, new MenuItem('address_referees.php?id=' . $this->id, get_label('Referees'), get_label('Referees statistics of [0]', $this->name))
			))
			, new MenuItem('#resources', get_label('Resources'), NULL, array
			(
				new MenuItem('address_albums.php?id=' . $this->id, get_label('Photos'), get_label('[0] photo albums', $this->name))
				, new MenuItem('address_videos.php?id=' . $this->id, get_label('Videos'), get_label('Videos from various events.'))
				// , new MenuItem('address_tasks.php?id=' . $this->id, get_label('Tasks'), get_label('Learning tasks and puzzles.'))
				// , new MenuItem('address_articles.php?id=' . $this->id, get_label('Articles'), get_label('Books and articles.'))
				// , new MenuItem('address_links.php?id=' . $this->id, get_label('Links'), get_label('Links to custom mafia web sites.'))
			))
		);

		// An address is a club's: it is found through the club.
		$h = new EntityHeader($this->name, $this->club_name, 'club_main.php?bck=1&id=' . $this->club_id);
		$h->off = ($this->flags & ADDRESS_FLAG_NOT_USED) != 0;
		if ($this->is_manager)
		{
			$h->prep = new MenuItem('address_management.php?id=' . $this->id, get_label('Management'), get_label('Manage [0].', $this->name));
		}

		$address_pic = new Picture(ADDRESS_PICTURE);
		$address_pic->set($this->id, $this->name, $this->flags, $this->icon);
		$h->art = card_art($address_pic, $this->name);
		if ($this->is_manager)
		{
			$h->actions = PageBase::capture(function() { show_address_buttons($this->id, $this->name, $this->flags, $this->club_id); });
		}

		// The street leads to the map, the city and the country to their pages.
		$where = place_links($this->city_id, $this->city_name, $this->country_id, $this->country_name);
		if ($this->address != '')
		{
			$street = $this->address;
			if ($this->url != '')
			{
				$street = '<a href="' . $this->url . '" target="_blank">' . $street . '</a>';
			}
			$where = '<span>' . $street . ', ' . $where . '</span>';
		}
		$h->fact('pin', $where);
		$this->club_pic->set($this->club_id, $this->club_name, $this->club_flags, $this->club_icon);
		$h->fact('users', PageBase::entity_link($this->club_pic, $this->club_name));

		$this->show_entity_header($h, $menu);
	}
}

?>