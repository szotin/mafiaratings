<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/user_location.php';

class CCCFilter
{
	private $name;
	private $flags;
	private $type;
	private $id;
	private $value;
	
	function get_type() { return $this->type; }
	function get_id() { return $this->id; }
	function get_code() { return $this->type . $this->id; }
	function get_flags() { return $this->flags; }
	
	function get_value()
	{
		if ($this->id >= 0)
		{
			return $this->value;
		}
		return NULL;
	}
	
	function __construct($name, $filter_str, $flags = 0)
	{
		global $_profile, $_lang;
	
		if (isset($_REQUEST[$name]))
		{
			$filter_str = $_REQUEST[$name];
		}
		
		$this->name = $name;
		$this->flags = $flags;
		$this->type = substr($filter_str, 0, 1);
		$this->id = substr($filter_str, 1);
		
		$this->value = '';
		switch ($this->type)
		{
			case CCCF_CLUB:
				if ($this->id < 0)
				{
					$this->value = '';
				}
				else if ($this->id == 0)
				{
					$this->value = get_label('My clubs');
					if ($_profile == NULL)
					{
						$loc = UserLocation::get();
			/*			echo '<pre>';
						print_r($loc);
						echo '</pre>';*/
						$this->type = CCCF_CITY;
						$this->id = $loc->get_region_id(true);
						if ($this->id <= 0)
						{
							$this->type = CCCF_COUNTRY;
							$this->id = $loc->get_country_id();
						}
					}
				}
				else
				{
					list ($this->value) = Db::record(get_label('club'), 'SELECT n.name FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $this->id);
				}
				break;
			case CCCF_CITY:
				if ($this->id <= 0)
				{
					$this->value = '';
				}
				else
				{
					list ($this->value) = Db::record(get_label('city'), 'SELECT n.name FROM cities c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $this->id);
				}
				break;
			case CCCF_COUNTRY:
				if ($this->id <= 0)
				{
					$this->value = '';
				}
				else
				{
					list ($this->value) = Db::record(get_label('country'), 'SELECT n.name FROM countries c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $this->id);
				}
				break;
		}
	}
	
	// The page of a city, a region or a country (include/place.php) is the list of the whole site
	// with the filter fixed on the place: there is nothing to choose, so the field is not drawn.
	static $fixed = false;

	// The list of the whole site this is the filter of, when it is also a page of a place
	// (PlacePageBase sets it): a city or a country chosen in it leads to the same list on the page of
	// that city or country.
	static $place_page = NULL;

	function show($title, $on_select = NULL)
	{
		if (CCCFilter::$fixed)
		{
			return;
		}
		$this->show_field($title, $on_select);
		if (!is_null(CCCFilter::$place_page) && is_null($on_select) && $this->id > 0)
		{
			$params = $_GET;
			unset($params[$this->name], $params['page'], $params['bck']);
			if ($this->type == CCCF_CITY)
			{
				$params = array('bck' => 1, 'city' => (int)$this->id) + $params;
				$label = get_label('City page');
			}
			else if ($this->type == CCCF_COUNTRY)
			{
				$params = array('bck' => 1, 'country' => (int)$this->id) + $params;
				$label = get_label('Country page');
			}
			else
			{
				return;
			}
			echo '<a class="ccc-place" href="' . htmlspecialchars(CCCFilter::$place_page . '?' . http_build_query($params), ENT_QUOTES, 'UTF-8') . '">' . PageBase::icon('pin') . $label . '</a>';
		}
	}

	private function show_field($title, $on_select)
	{
		// The field and its button go together, the button drawn over the right end of the field
		// whatever is around them. The list opens as soon as the field is focused, so the button is
		// the cross that clears the filter - the same as the one of the search for a player - unless
		// the filter cannot be cleared (CCCF_NO_ALL): then it is the arrow that opens the list.
		echo '<span class="dd-wrap"><input type="text" class="dropdown" id="' . $this->name . '" value="' . $this->value . '" title="' . $title . '" placeholder="' . get_label('Select country/city/club') . '"/>';
		if ($this->flags & CCCF_NO_ALL)
		{
			echo '<button type="button" class="dropdown-btn" onclick="cccDrop()" aria-label="' . $title . '"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>';
		}
		else
		{
			$all = CCCF_CLUB . CCCF_ALL;
			$clear = '$(\'#' . $this->name . '\').val(\'\'); ' . (is_null($on_select) ? 'goTo({ ' . $this->name . ': \'' . $all . '\', page: undefined })' : $on_select . '(\'' . $all . '\')');
			echo '<button type="button" class="small_icon" onclick="' . $clear . '" title="' . get_label('Clear') . '">' . PageBase::icon('close') . '</button>';
		}
		echo '</span>';
//		echo '<button class="small_icon" onclick="goTo({ccc:undefined,page:undefined})"><img src="images/clear.png" width="12"></button>';
//		echo '<button class="dropdown-btn" onclick="cccDrop()"><img src="images/down.png" width="16" height="16"></button>';
?>
		<script>
		$.widget( "custom.catcomplete", $.ui.autocomplete,
		{
			_renderMenu: function(ul, items)
			{
				var that = this,
				currentCategory = "";
				$.each( items, function( index, item )
				{
					if ( item.category != currentCategory )
					{
						ul.append( "<li class='ui-autocomplete-category'>" + item.category + "</li>" );
						currentCategory = item.category;
					}
					that._renderItemData( ul, item );
				});
			}
		});
		
		function cccDrop()
		{
			$("#<?php echo $this->name; ?>").focus().select();
			
		}
	
		$("#<?php echo $this->name; ?>").catcomplete(
		{ 
			source: function( request, response )
			{
				$.getJSON("api/control/ccc.php",
				{
					flags: "<?php echo $this->flags; ?>",
					term: $("#<?php echo $this->name; ?>").val()
				}, response);
			},	
			select: function(event, ui) { <?php if (is_null($on_select)) echo 'goTo({ ccc: ui.item.code, page: undefined });'; else echo $on_select . '(ui.item.code)'; ?>; },
			minLength: 0,
		})
		.on("focus", function() { $(this).catcomplete("search", ''); });
		</script>
<?php
	}
}

?>