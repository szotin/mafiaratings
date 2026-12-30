<?php

require_once 'include/club.php';
require_once 'include/pages.php';
require_once 'include/cards.php';

define('PAGE_SIZE', USERS_PAGE_SIZE);

class Page extends ClubPageBase
{
	private $user_id;
	private $user_name;
	
	protected function prepare()
	{
		global $_profile, $_lang;
	
		parent::prepare();
		
		if (!$this->is_manager)
		{
			check_permissions(PERMISSION_CLUB_REFEREE, $this->id);
		}
		$this->user_id = 0;
		if (page_user_id() > 0)
		{
			$this->user_id = page_user_id();
			$query = new DbQuery(
				'SELECT nu.name'.
				' FROM users u'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' WHERE u.id = ?', $this->user_id);
			if ($row = $query->next())
			{
				list($this->user_name) = $row;
				list($is_member) = Db::record(get_label('user'), 'SELECT count(*) FROM club_regs WHERE user_id = ? AND club_id = ?', $this->user_id, $this->id);
				if ($is_member <= 0)
				{
					$this->errorMessage(get_label('[0] is not a member of [1].', $this->user_name, $this->name));
					$this->user_id = 0;
				}
			}
			else
			{
				$this->errorMessage(get_label('Player not found.'));
				$this->user_id = 0;
			}
		}
	}
	
	protected function show_body()
	{
		global $_profile, $_page, $_lang;
		
		$condition = new SQL('u.id = uc.user_id AND uc.club_id = ?', $this->id);
		if ($this->user_id > 0)
		{
			$pos_query = new DbQuery(
				'SELECT count(*)'.
				' FROM club_regs uc'.
				' JOIN users u ON uc.user_id = u.id'.
				' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
				' WHERE uc.club_id = ? AND nu.name < ?', $this->id, $this->user_name);
			list($user_pos) = $pos_query->next();
			$_page = floor($user_pos / PAGE_SIZE);
		}
		
		$club_reg_pic = new Picture(USER_CLUB_PICTURE, $this->user_pic);
		$club_pic = new Picture(CLUB_PICTURE);
		
		list ($count) = Db::record(get_label('user'), 'SELECT count(*) FROM users u, club_regs uc WHERE ', $condition);
		
		// The list of the v3 design, after ratings.php: the search and the count in a toolbar, the
		// button that adds a member at its end, the table in a sheet.
		echo '<form method="get" name="viewForm">';
		echo '<input type="hidden" name="id" value="' . $this->id . '">';
		echo '<div class="toolbar"><div class="field grow">' . PageBase::icon('search');
		show_user_input('page', $this->user_name, 'club=' . $this->id, get_label('Go to the page where a specific user is located.'));
		echo '</div><span class="count">' . get_label('[0] members', number_format($count)) . '</span>';
		if ($this->is_manager)
		{
			echo '<a class="btn tb-create" href="#" onclick="addMember(); return false;">' . PageBase::icon('plus') . '<span>' . get_label('Add club member') . '</span></a>';
		}
		echo '</div></form>';
		show_pages_navigation(PAGE_SIZE, $count);
		
		// The headings wrap and a long name of a club is cut, so that the table stays within its
		// sheet - see .th-wrap in site.css.
		echo '<div class="sheet"><table class="tbl th-wrap">';
		echo '<thead><tr>';
		if ($this->is_manager)
		{
			echo '<th scope="col"></th>';
		}
		echo '<th scope="col">' . get_label('User') . '</th>';
		if ($this->is_manager)
		{
			echo '<th class="p2" scope="col">' . get_label('Email') . '</th>';
		}
		echo '<th class="p3" scope="col">' . get_label('Club') . '</th>';
		echo '<th class="num" scope="col">' . get_label('Permissions') . '</th></tr></thead><tbody>';

		$query = new DbQuery(
			'SELECT u.id, nu.name, u.email, u.icon, uc.flags, uc.icon, c.id, nc.name, c.flags, c.icon, ni.name, u.flags' .
			' FROM club_regs uc' .
			' JOIN users u ON uc.user_id = u.id' .
			' JOIN names nu ON nu.id = u.name_id AND (nu.langs & '.$_lang.') <> 0'.
			' JOIN cities i ON u.city_id = i.id'.
			' JOIN names ni ON ni.id = i.name_id AND (ni.langs & '.$_lang.') <> 0'.
			' LEFT OUTER JOIN clubs c ON u.club_id = c.id' .
			' LEFT OUTER JOIN names nc ON nc.id = c.name_id AND (nc.langs & '.$_lang.') <> 0'.
			' WHERE uc.club_id = ?' .
			' ORDER BY nu.name LIMIT ' . ($_page * PAGE_SIZE) . ',' . PAGE_SIZE,
			$this->id);
		while ($row = $query->next())
		{
			list($id, $name, $email, $icon, $club_reg_flags, $club_reg_icon, $club_id, $club_name, $club_flags, $club_icon, $city, $user_flags) = $row;
		
			echo '<tr' . ($id == $this->user_id ? ' class="me"' : '') . '>';
			if ($this->is_manager)
			{
				// The actions of the row under "≡" - see card_row_menu(). The profile is the club's to
				// edit only for the members it is the main club of.
				$items = array(array('editClubAccess(' . $id . ', ' . $this->id . ')', 'edit.png', get_label('Change registration')));
				if ($club_id == $this->id)
				{
					$items[] = array('mr.editUser(' . $id . ')', 'user.png', get_label('Edit profile'));
				}
				// A member nobody has ever signed in to - one the club made for a player who has since
				// signed up by themselves - is the club's to merge into another member (merge in
				// api/ops/user.php). The site's administrator merges any.
				if (($user_flags & USER_FLAG_NO_PASSWORD) != 0 || $this->_admin)
				{
					$items[] = array('mergeMember(' . $id . ')', 'merge.png', get_label('Merge into another member'));
				}
				$items[] = array('removeMember(' . $id . ', ' . json_encode($name) . ')', 'delete.png', get_label('Remove from club'));
				echo '<td class="tb-btns">' . card_row_menu($items, $name) . '</td>';
			}

			$club_reg_pic->set($id, $name, 0, $club_reg_icon, 'c' . $this->id)->set($id, $name, 0, $icon);
			$marks = $this->is_manager ? card_account_marks($user_flags, $email) : '';
			echo '<td><a class="who" href="user_info.php?id=' . $id . '&bck=1">' . card_avatar_of($club_reg_pic, $id, $name, '') .
				'<span class="who-txt"><span class="who-name">' . $name . '</span><span class="who-sub">' . $marks . $city . '</span></span></a></td>';
			if ($this->is_manager)
			{
				echo '<td class="p2 dim">';
				if ($club_id == $this->id)
				{
					// It breaks before its "@" when the column is narrow: it has no spaces, and
					// unbroken it held the table wider than its sheet.
					echo str_replace('@', '<wbr>@', (string)$email);
				}
				echo '</td>';
			}
			echo '<td class="p3">' . card_club($club_pic, $club_id, $club_name, $club_icon) . '</td>';
			
			echo '<td class="num perms">';
			echo PageBase::perm_icon(($club_reg_flags & USER_PERM_PLAYER) ? USER_PERM_PLAYER : 0);
			echo PageBase::perm_icon(($club_reg_flags & USER_PERM_REFEREE) ? USER_PERM_REFEREE : 0);
			echo PageBase::perm_icon(($club_reg_flags & USER_PERM_MANAGER) ? USER_PERM_MANAGER : 0);
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		show_pages_navigation(PAGE_SIZE, $count);
	}
	
	protected function js()
	{
?>		
		function addClubMember(id, onSuccess)
		{
			if (!isSet(onSuccess))
				onSuccess = refr;
			dlg.form("form/registration_create.php?club_id=" + id, onSuccess, 400);
		}

		function editClubAccess(userId, clubId)
		{
			dlg.form("form/user_access.php?user_id=" + userId + "&club_id=" + clubId, refr, 400);
		}

		function addMember()
		{
			addClubMember(<?php echo $this->id; ?>, function(data)
			{
				goTo({ id: data.club_id, page: -data.user_id });
			});
		}
		
		function mergeMember(userId)
		{
			dlg.form("form/user_merge.php?user_id=" + userId + "&club_id=<?php echo $this->id; ?>", function() { goTo({ page: undefined }); }, 480);
		}

		function removeMember(userId, userName)
		{
			let msg = "<?php echo get_label('Are you sure you want to remove {name}?'); ?>";
			dlg.yesNo(msg.replaceAll("{name}", userName), null, null, function()
			{
				json.post("api/ops/club.php", { op: "remove_member", club_id: <?php echo $this->id; ?>, user_id: userId }, function() { goTo({ page: undefined }); });
			});
		}
		
<?php
	}
}

$page = new Page();
$page->run(get_label('Members'));

?>