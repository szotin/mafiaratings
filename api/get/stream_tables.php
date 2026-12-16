<?php

require_once '../../include/api.php';
require_once '../../include/stream.php';

define('CURRENT_VERSION', 0);

// What every table of a tournament is doing right now: whether it is on the air, which scene
// its OBS is on, and which scenes it could be asked for. The control page asks this every few
// seconds - see the pult in streams.php.
//
// Deliberately not part of api/get/stream.php. That one is asked by the browser sources
// themselves, every few seconds, from every table in the hall, and what it answers is how one
// table is set up; it also writes down that the machine asking is alive. This is the other way
// round - one page asking about every table, writing nothing - and keeping them apart means a
// change to the control page can never slow down or disturb the sources.
class ApiPage extends GetApiPageBase
{
	protected function prepare_response()
	{
		$tournament_id = (int)get_optional_param('tournament_id', 0);
		// Which of the two the page asking is standing under, read the way api/ops/stream.php
		// reads it when it writes: a tournament named outright wins over a round.
		$event_id = ($tournament_id > 0) ? 0 : (int)get_optional_param('event_id', 0);
		$owner = stream_owner($tournament_id, $event_id);
		if (is_null($owner))
		{
			throw new Exc(get_label('Unknown [0]', get_label('tournament')));
		}

		// The same people who may press the buttons may see what the buttons would be pressed
		// over. Nothing here is secret, but the names of a club's scenes are its own business.
		stream_check_owner_permissions($owner);

		$this->response['tables'] = stream_tables_state($owner, stream_table_count($owner));
	}

	protected function get_help()
	{
		$help = new ApiHelp(PERMISSION_CLUB_MANAGER | PERMISSION_TOURNAMENT_MANAGER | PERMISSION_EVENT_MANAGER | PERMISSION_CLUB_REFEREE | PERMISSION_TOURNAMENT_REFEREE | PERMISSION_EVENT_REFEREE,
			'What every table of a tournament is doing: whether it is on the air, the scene its OBS is on, and the scenes it can be asked for.');
		$help->request_param('tournament_id', 'Tournament id.', 'event_id is used.');
		$help->request_param('event_id', 'Event id. When it is a round of a tournament, the tables of the tournament are returned; when it is an event of its own, its own.', 'tournament_id is used.');

		$param = $help->response_param('tables', 'One entry per table, in the order the tables are numbered.');
			$param->sub_param('num', 'Table number, counted from one.');
			$param->sub_param('scenes', 'The scenes the OBS at this table reported, which are the ones it can be asked for. Empty where it has not said - an OBS whose page permissions are too low to be asked, or a table no source has ever opened on.');
			$param->sub_param('current', 'The scene the table is showing, as well as we can tell: what its OBS last said while that is fresh, otherwise the last thing anybody asked for. Empty where neither is known.');
			$param->sub_param('sure', 'Whether the scene in "current" is what OBS reported (1) or only the last thing asked for (0). A table that has gone quiet keeps the order standing against it, but nothing has confirmed it.');
			$param->sub_param('obs', '1 when this table is allowed to change scenes in OBS at all, 0 when it has been taken off OBS.');
			$param->sub_param('roles', '1 when what this table sends out names the roles, 0 when it does not. A table\'s own answer: one table of a hall may be shown with the roles while the next is not.');
			$param->sub_param('live', '1 when OBS at this table was streaming when it last reported, 0 when it was not, -1 when there is no fresh word either way.');
			$param->sub_param('silent', 'How many seconds ago the table last reported, or -1 where it never has.');
			$param->sub_param('switching', '1 when the game being played at this table moves the scenes on by itself, 0 when the scenes are left to be changed by hand.');
			$param->sub_param('phases', 'The scene each of the phases a hall is run by comes to at this table, as phase to scene name. It is what lets one press ask every table for the same phase in its own scene names.');

		return $help;
	}
}

$page = new ApiPage();
$page->run('Tables of a stream', CURRENT_VERSION);

?>
