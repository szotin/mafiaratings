<?php

require_once '../include/session.php';
require_once '../include/city.php';
require_once '../include/country.php';
require_once '../include/timezone.php';

initiate_session();

try
{
	dialog_title(get_label('Delete city'));

	if ($_profile == NULL || !$_profile->is_admin())
	{
		throw new FatalExc(get_label('No permissions'));
	}
	
	if (!isset($_REQUEST['id']))
	{
		throw new FatalExc(get_label('Unknown [0]', get_label('city')));
	}
	$id = $_REQUEST['id'];
	
	list($name) = Db::record(get_label('city'), 'SELECT n.name FROM cities c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $id);

	echo '<table class="dialog_form" width="100%">';
	echo '<tr><td width="300"><label for="form-repl">'.get_label('Replace [0] with: ', $name).'</label></td><td>';
	$query = new DbQuery('SELECT c.id, n.name FROM cities c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id <> ? ORDER BY n.name', $id);
	echo '<select id="form-repl">';
	while ($row = $query->next())
	{
		show_option((int)$row[0], -1, $row[1]);
	}
	echo '</select>';
	echo '</td></tr>';
	echo '<tr><td colspan="2" align="right"><label><input type="checkbox" id="form-keep" checked> ' . get_label('keep the deleted city names as possible alternatives to the replacement city name') . '</label></td></tr>';
	echo '</table>';
	
?>
	<script>
	function commit(onSuccess)
	{
		json.post("api/ops/city.php",
		{
			op: 'delete'
			, city_id: <?php echo $id; ?>
			, repl_id: $("#form-repl").val()
			, keep_name: ($('#form-keep').attr('checked') ? 1 : 0)
		},
		onSuccess);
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