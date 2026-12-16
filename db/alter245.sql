-- Whether a stream names the roles becomes a setting of the table - STREAM_FLAG_HIDE_ROLES,
-- 0x40000 in the flags of a stream row. It was a flag of the round, which a tournament handed
-- down to all of its rounds, so one answer covered a whole hall; a club with a show table beside
-- its ordinary ones needs the roles on one table and off the rest.
--
-- No column is added: the bit goes into the flags that are already there. What has to be done is
-- to put every table where it stands today, so that nothing changes for anybody when this lands.
--
-- The tournament's own flag is not always what its tables are doing. A round gets the flag from
-- its tournament when it is created, and the stream settings page has been writing both; a
-- tournament whose roles were turned off a year into it has rounds that say one thing and a
-- tournament row that says another. The round being played is the one that counts, so the
-- tournament is brought into line with its newest round first, and the tables follow from there.

-- 1. The tournament says what its newest round says. Tournaments with no rounds keep their own
--    answer: there is nothing to read it from.
UPDATE tournaments t
  SET t.flags = t.flags | 0x20000000
  WHERE (
    SELECT (e.flags & 0x40000) <> 0 FROM events e
      WHERE e.tournament_id = t.id ORDER BY e.start_time DESC, e.id DESC LIMIT 1
  );

UPDATE tournaments t
  SET t.flags = t.flags & ~0x20000000
  WHERE NOT (
    SELECT (e.flags & 0x40000) <> 0 FROM events e
      WHERE e.tournament_id = t.id ORDER BY e.start_time DESC, e.id DESC LIMIT 1
  );

-- 2. Every table of a tournament starts where its tournament now stands.
UPDATE tournament_streams s JOIN tournaments t ON t.id = s.tournament_id
  SET s.flags = s.flags | 0x40000
  WHERE (t.flags & 0x20000000) <> 0;

UPDATE tournament_streams s JOIN tournaments t ON t.id = s.tournament_id
  SET s.flags = s.flags & ~0x40000
  WHERE (t.flags & 0x20000000) = 0;

-- 3. And every table of an event of its own, where the event's own flag is all there is. These
--    rows belong to events that are not rounds of anything - a round keeps its settings on its
--    tournament - so the event is read directly.
UPDATE event_streams s JOIN events e ON e.id = s.event_id
  SET s.flags = s.flags | 0x40000
  WHERE (e.flags & 0x40000) <> 0;

UPDATE event_streams s JOIN events e ON e.id = s.event_id
  SET s.flags = s.flags & ~0x40000
  WHERE (e.flags & 0x40000) = 0;
