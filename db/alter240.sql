-- Requests for creating a league are gone: a league is made at once (op create in
-- api/ops/league.php), and nothing has written to this table since.
DROP TABLE IF EXISTS league_requests;

-- A club joins a league at once, whoever adds it - the managers of the other side are told and
-- can take it out again (op add_club in api/ops/league.php). A request of a club that waits for
-- the league, or an invitation of the league that waits for the club, is a member now.
UPDATE league_clubs SET flags = 0 WHERE flags <> 0;
