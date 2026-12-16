-- What the OBS at a table is actually doing, as its own browser source reports it. Until now the site
-- stored only what had been asked of the table - the standing order in `scene` - and the stream
-- settings page showed that as though it were the truth. The source has always known both of these; it
-- simply had nowhere to put them.
--
-- obs_scene - the scene OBS says it is on, '' where it has not said. It is not the same as `scene`:
-- that one is an order somebody gave, which may have come to nothing - a scene since renamed, a source
-- not allowed to switch - and which the game moves on by itself anyway.
-- obs_live - whether OBS was streaming when it last reported: 1 yes, 0 no, -1 it has not said.
--
-- How fresh both are is `seen_time`, which the same heartbeat already keeps: a table that stopped
-- reporting keeps the last thing it said, and only the time tells that nobody is listening any more.
ALTER TABLE tournament_streams
  ADD COLUMN obs_scene VARCHAR(128) NOT NULL DEFAULT '' AFTER scenes,
  ADD COLUMN obs_live TINYINT(1) NOT NULL DEFAULT -1 AFTER obs_scene;

ALTER TABLE event_streams
  ADD COLUMN obs_scene VARCHAR(128) NOT NULL DEFAULT '' AFTER scenes,
  ADD COLUMN obs_live TINYINT(1) NOT NULL DEFAULT -1 AFTER obs_scene;
