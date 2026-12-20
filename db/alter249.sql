-- A team of its own for every tournament. A registration used to look the team up by the name alone, so a
-- team of one tournament was joined to the teams of the same name in others: its last player there could
-- not be removed, nor the tournament that owned it deleted, and editing the registration of such a player
-- made a second team of the same name. The team is looked up in its tournament now - see find_team() in
-- api/ops/tournament.php.
--
-- First the teams that are missing, then the registrations go to the team of their own tournament, and
-- then the teams left without players are deleted, as the site does it itself.
INSERT INTO tournament_teams (tournament_id, name)
	SELECT DISTINCT r.tournament_id, t.name
	FROM tournament_regs r
	JOIN tournament_teams t ON t.id = r.team_id
	LEFT OUTER JOIN tournament_teams o ON o.tournament_id = r.tournament_id AND o.name = t.name
	WHERE t.tournament_id <> r.tournament_id AND o.id IS NULL;

UPDATE tournament_regs r
	JOIN tournament_teams t ON t.id = r.team_id
	JOIN (SELECT tournament_id, name, MIN(id) AS id FROM tournament_teams GROUP BY tournament_id, name) o
		ON o.tournament_id = r.tournament_id AND o.name = t.name
	SET r.team_id = o.id
	WHERE t.tournament_id <> r.tournament_id;

DELETE t FROM tournament_teams t
	LEFT OUTER JOIN tournament_regs r ON r.team_id = t.id
	WHERE r.user_id IS NULL;
