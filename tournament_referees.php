<?php

require_once 'include/tournament.php';
require_once 'include/referees_view.php';

class Page extends TournamentPageBase
{
	use RefereesPage;
	
	protected function prepare()
	{
		parent::prepare();
		$this->prepare_referees(0x0009); // the rating games, no canceled ones
	}
	
	protected function show_body()
	{
		$condition = new SQL(' AND g.tournament_id = ?', $this->id);
		$condition->add($this->referees_filter_condition(array('rating', 'canceled')));
		
		$tournament_reg_pic =
			new Picture(USER_TOURNAMENT_PICTURE,
			new Picture(USER_CLUB_PICTURE,
			$this->user_pic));
		$tournament_id = $this->id;
		$club_id = $this->club_id;
		$player = array(', tu.flags, cu.flags', new SQL(
				' LEFT OUTER JOIN tournament_regs tu ON tu.tournament_id = ? AND tu.user_id = u.id' .
				' LEFT OUTER JOIN club_regs cu ON cu.club_id = ? AND cu.user_id = u.id', $this->id, $this->club_id),
			function($row, $extra) use ($tournament_reg_pic, $tournament_id, $club_id)
		{
			list($id, $name, $flags) = $row;
			list($tournament_reg_flags, $club_reg_flags) = $extra;
			$tournament_reg_pic->
				set($id, $name, $tournament_reg_flags, 't' . $tournament_id)->
				set($id, $name, $club_reg_flags, 'c' . $club_id)->
				set($id, $name, $flags);
			return card_avatar_of($tournament_reg_pic, $id, $name, '');
		});
		$this->show_referees($condition, NULL, array('rating', 'canceled'), false, $player);
	}
	
	protected function js()
	{
		parent::js();
?>
		function filterChanged()
		{
			goTo({filter: checkboxFilterFlags(), page: 0});
		}
<?php
	}
}

$page = new Page();
$page->run(get_label('Referees'));

?>