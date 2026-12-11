<?php

// Puts back on the map the cities and the addresses that have no coordinates - lat and lon both 0,
// which is what a row gets when nobody has found it on the map: an address made on a server without
// the key of Google Maps, or whose picture could not be fetched, or a city made before coordinates
// were kept. Such a place is taken to be in the Gulf of Guinea, and every tournament it touches gets
// a traveling distance and a guest coefficient of thousands of miles.
//
// Cities go first, so that an address Google cannot find is put where its city is, and not at 0, 0
// again. After every place that is found, the tournaments it touches are counted again
// (update_city_travel() and update_address_travel() in include/tournament.php).
//
// A place Google cannot find either is left as it is and named in the log; the run goes on past
// it. Nothing is found without the key of Google Maps, so then nothing is done at all.
//
// It is meant to be run by hand from the maintenance tasks, as many times as needed: every run
// looks only at the places that are still at 0, 0.

require_once 'include/updater.php';
require_once 'include/tournament.php';

class RestoreGeoCoordinates extends Updater
{
	function __construct()
	{
		parent::__construct(__FILE__);
	}

	//-------------------------------------------------------------------------------------------------------
	// RestoreGeoCoordinates.cities
	//-------------------------------------------------------------------------------------------------------
	function cities_task($items_count)
	{
		if (GOOGLE_API_KEY == '')
		{
			$this->error('The key of Google Maps is not set on this server.');
			return 0;
		}

		$last_city_id = isset($this->vars->city) ? (int)$this->vars->city : 0;
		$cities = array();
		$query = new DbQuery(
			'SELECT ct.id, nct.name, ncr.name'.
			' FROM cities ct'.
			' JOIN countries cr ON cr.id = ct.country_id' .
			' JOIN names nct ON nct.id = ct.name_id AND (nct.langs & ' . LANG_ENGLISH . ') <> 0' .
			' JOIN names ncr ON ncr.id = cr.name_id AND (ncr.langs & ' . LANG_ENGLISH . ') <> 0' .
			' WHERE ct.id > ? AND ct.lat = 0 AND ct.lon = 0'.
			' ORDER BY ct.id'.
			' LIMIT ' . $items_count,
			$last_city_id);
		while ($row = $query->next())
		{
			$cities[] = $row;
		}

		$count = 0;
		foreach ($cities as $city)
		{
			list($city_id, $city_name, $country_name) = $city;
			++$count;
			$this->vars->city = (int)$city_id;
			try
			{
				$coord = get_address_coordinates($city_name . ', ' . $country_name);

				Db::begin();
				Db::exec(get_label('city'), 'UPDATE cities SET lat = ?, lon = ? WHERE id = ?', $coord->lat, $coord->lng, $city_id);
				$log_details = new stdClass();
				$log_details->lat = $coord->lat;
				$log_details->lon = $coord->lng;
				db_log(LOG_OBJECT_CITY, 'put on the map', $log_details, $city_id);
				$tournaments = update_city_travel($city_id);
				Db::commit();

				$this->info('City ' . $city_id . ' (' . $city_name . ', ' . $country_name . '): ' . $coord->lat . ', ' . $coord->lng . '. Tournaments counted again: ' . $tournaments . '.');
			}
			catch (Exception $e)
			{
				Db::rollback();
				$this->error('City ' . $city_id . ' (' . $city_name . ', ' . $country_name . ') is not found: ' . $e->getMessage());
			}

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}

	//-------------------------------------------------------------------------------------------------------
	// RestoreGeoCoordinates.addresses
	//-------------------------------------------------------------------------------------------------------
	function addresses_task($items_count)
	{
		if (GOOGLE_API_KEY == '')
		{
			$this->error('The key of Google Maps is not set on this server.');
			return 0;
		}

		$last_address_id = isset($this->vars->address) ? (int)$this->vars->address : 0;
		$addresses = array();
		$query = new DbQuery('SELECT id, address FROM addresses WHERE id > ? AND lat = 0 AND lon = 0 ORDER BY id LIMIT ' . $items_count, $last_address_id);
		while ($row = $query->next())
		{
			$addresses[] = $row;
		}

		$count = 0;
		foreach ($addresses as $address)
		{
			list($address_id, $address_text) = $address;
			++$count;
			$this->vars->address = (int)$address_id;
			try
			{
				Db::begin();
				// Not found by Google, the address is put where its city is - load_map_info() does that.
				update_address_map_info($address_id);
				list($lat, $lon) = Db::record(get_label('address'), 'SELECT lat, lon FROM addresses WHERE id = ?', $address_id);
				Db::commit();

				if ($lat == 0 && $lon == 0)
				{
					$this->error('Address ' . $address_id . ' (' . $address_text . ') is not found, and its city has no coordinates either.');
				}
				else
				{
					$this->info('Address ' . $address_id . ' (' . $address_text . '): ' . $lat . ', ' . $lon . '.');
				}
			}
			catch (Exception $e)
			{
				Db::rollback();
				$this->error('Address ' . $address_id . ' (' . $address_text . '): ' . $e->getMessage());
			}

			if (!$this->canDoOneMoreItem())
			{
				break;
			}
		}
		return $count;
	}
}

$updater = new RestoreGeoCoordinates();
$updater->run();

?>
