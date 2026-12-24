<?php

require_once 'include/page_base.php';
require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/languages.php';
require_once 'include/address.php';

define('COLUMN_COUNT', DEFAULT_COLUMN_COUNT);
define('COLUMN_WIDTH', (100 / COLUMN_COUNT));

class Page extends ClubPageBase
{
	// Making one of the club, beside its menu "≡". See PageBase::create_button().
	protected function create_action()
	{
		return PageBase::create_button('address', 'c' . $this->id);
	}

	protected function show_body()
	{
		global $_profile, $_lang;
	
		$can_edit = $this->is_manager || $this->is_referee;
		$default_addr_id = club_default_address_id($this->id);
		
		echo '<p><table class="bordered light" width="100%"><tr class="darker"><td colspan="5"><b>' . get_label('Addresses') . '</b></td></tr>';
		$column_count = 0;
		$addr_count = 0;
		$address_pics = new Picture(ADDRESS_PICTURE);
		$query = new DbQuery(
			'SELECT a.id, na.name, a.address, a.map_url, a.flags, a.icon, nct.name, ncr.name' .
				', (SELECT count(*) FROM events e WHERE e.address_id = a.id) cnt FROM addresses a' . 
				' JOIN names na ON na.id = a.name_id AND (na.langs & '.$_lang.') <> 0' .
				' JOIN cities ct ON a.city_id = ct.id' .
				' JOIN countries cr ON ct.country_id = cr.id' .
				' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & '.$_lang.') <> 0' .
				' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & '.$_lang.') <> 0' .
				' WHERE a.club_id = ?' .
				' ORDER BY (a.flags & ' . ADDRESS_FLAG_NOT_USED . '), cnt DESC, na.name',
			$this->id);
		while ($row = $query->next())
		{
			list ($addr_id, $addr_name, $addr, $addr_url, $addr_flags, $addr_icon, $addr_city, $addr_country, $use_count) = $row;
			if (($addr_flags & ADDRESS_FLAG_NOT_USED) != 0 && $use_count <= 0 && !$can_edit)
			{
				continue;
			}
			
			if ($column_count == 0)
			{
				if ($addr_count > 0)
				{
					echo '</tr>';
				}
				echo '<tr>';
			}

			echo '<td width="' . COLUMN_WIDTH . '%" align="center" valign="top"';
			if (($addr_flags & ADDRESS_FLAG_NOT_USED) != 0)
			{
				echo ' class="dark">';
			}
			else
			{
				echo ' class="light">';
			}
			
			echo '<table class="transp" width="100%">';
			if ($can_edit)
			{
				echo '<tr class="darker"><td align="left" style="padding: 2px;">';
				show_address_buttons($addr_id, $addr_name, $addr_flags, $this->id);
				echo '</td></tr>';
			}
			
			echo '<tr><td align="center"><a href="address_info.php?bck=1&id=' . $addr_id . '">';
			echo '<b>' . $addr_name . '</b><br>';
			if ($addr_id == $default_addr_id)
			{
				echo '<span class="reg-role" title="' . get_label('The forms of new events and tournaments offer this address first.') . '">' . get_label('default address') . '</span><br>';
			}
			$address_pics->set($addr_id, $addr_name, $addr_flags, $addr_icon);
			$address_pics->show(ICONS_DIR, false);
			echo '<br></a>' . addr_label($addr, $addr_city, $addr_country) . '<br>';
			
			echo '</td></tr></table>';
			echo '</td>';
			
			++$addr_count;
			++$column_count;
			if ($column_count >= COLUMN_COUNT)
			{
				$column_count = 0;
			}
		}
		if ($addr_count > 0)
		{
			if ($column_count > 0)
			{
				echo '<td colspan="' . (COLUMN_COUNT - $column_count) . '">&nbsp;</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}
}

$page = new Page();
$page->run(get_label('Addresses'));

?>