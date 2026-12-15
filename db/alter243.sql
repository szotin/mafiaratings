-- The notifications on the site, in place of an email for each of them: a comment, an invitation of a
-- club, an accepted registration, a new club for the administrators. The text is written in the
-- language of the user when the notification is made. is_read - the user saw it on the site;
-- email_time - when it went out in the daily email (NULL - not yet, or never: the user does not want
-- the email; 0 - not for the email: it came while the email was off). priority - how soon the email
-- with it should go: 0 - it can wait, 1 - as usual, 2 - urgent (a registration accepted, an event
-- canceled or moved).
CREATE TABLE notifications (
  id INT(11) NOT NULL AUTO_INCREMENT,
  user_id INT(11) NOT NULL,
  time INT(11) NOT NULL,
  type TINYINT(2) NOT NULL,
  obj_id INT(11) NOT NULL,
  text TEXT NOT NULL,
  url VARCHAR(512) NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  email_time INT(11) NULL DEFAULT NULL,
  priority TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY notification_user_read (user_id, is_read),
  KEY notification_digest (is_read, email_time),
  CONSTRAINT notification_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Who has got a mailing of a club, and when. Not the notifications themselves: a user deletes those, and
-- would get the mailing again while it is being sent.
CREATE TABLE event_mailing_recipients (
  mailing_id INT(11) NOT NULL,
  user_id INT(11) NOT NULL,
  time INT(11) NOT NULL,
  PRIMARY KEY (mailing_id, user_id),
  KEY event_mailing_recipient_user (user_id),
  CONSTRAINT event_mailing_recipient_mailing FOREIGN KEY (mailing_id) REFERENCES event_mailings (id) ON DELETE CASCADE,
  CONSTRAINT event_mailing_recipient_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Before, the mailings were emails (obj 5 - EMAIL_OBJ_EVENT_INVITATION, obj_id - the mailing): those
-- who got one have got it.
INSERT INTO event_mailing_recipients (mailing_id, user_id, time)
  SELECT e.obj_id, e.user_id, MIN(e.send_time)
  FROM emails e
  JOIN event_mailings m ON m.id = e.obj_id
  WHERE e.obj = 5
  GROUP BY e.obj_id, e.user_id;

-- The address an email was sent to. The link that confirms a new address of a user (EMAIL_OBJ_SIGN_IN)
-- changes the address to this one, not to whatever the link says: the link can be edited, and
-- another's address in an account is a way to their account - the accounts are merged by equal
-- addresses. NULL - an email that does not need it, or one sent before.
ALTER TABLE emails ADD COLUMN email VARCHAR(256) NULL DEFAULT NULL;

-- What the statements below overwrite, as it was: afterwards nothing tells who had what - 0x10 of
-- club_regs is cleared everywhere. The daily email is turned off below for whoever unsubscribed from the
-- mailings of a club, and some of them did not do it themselves: a manager of the club could unsubscribe
-- a member (the unsubscribe op of api/ops/user.php, removed now). With these, it can be given back:
--   UPDATE users u JOIN alter243_users_backup b ON b.id = u.id SET u.flags = u.flags | 0x100 WHERE ...;
-- Temporary: a later migration drops them, once it is clear nothing is to be put back.
CREATE TABLE alter243_users_backup ENGINE=InnoDB DEFAULT CHARSET=utf8 AS SELECT id, flags, email FROM users;
CREATE TABLE alter243_club_regs_backup ENGINE=InnoDB DEFAULT CHARSET=utf8 AS SELECT user_id, club_id, flags FROM club_regs WHERE (flags & 0x10) <> 0;

-- One email for everything now, so one switch for it: 0x100, which every account had on unless its
-- user turned it off. 0x200 (changes in what they manage) was on for everybody as well, and meant
-- something only for the managers - it is not used any more, and nobody gets the email by it.
-- A manager or an administrator with 0x100 off and 0x200 on is left with the daily email off, though
-- their work comes in it now: 0x200 was on by default and says nothing, 0x100 off is a "no" they said
-- themselves. Their work is on the site, in their notifications; who should have the email after all
-- can be found in alter243_users_backup above.
UPDATE users SET flags = flags & ~0x200;

-- The mailings of a club are notifications now, and they go to every member of the club: there is no
-- subscription to a club any more (0x10 in club_regs). Whoever does not want the emails turns off the
-- daily one - so whoever unsubscribed from the mailings of a club of theirs (0x10 off: every way into a
-- club turned it on) gets the daily email turned off, or those mailings would come to them by email again.
-- Even if they are still subscribed to another club: better a missed email than one they refused.
-- But not the administrators (0x8) and the managers (0x4) of a club, a league, a tournament or a series:
-- the daily email brings their work now - new registrations, requests of the leagues, bug reports -
-- which came by 0x200 before, on for everybody by default. Most of them unsubscribed from the mailings
-- of their own club, the ones they send themselves; that was not a "no" to the emails.
UPDATE users u SET u.flags = u.flags & ~0x100
  WHERE EXISTS (SELECT 1 FROM club_regs r WHERE r.user_id = u.id AND (r.flags & 0x10) = 0)
  AND (u.flags & 0x8) = 0
  AND NOT EXISTS (SELECT 1 FROM club_regs r WHERE r.user_id = u.id AND (r.flags & 0x4) <> 0)
  AND NOT EXISTS (SELECT 1 FROM league_managers lm WHERE lm.user_id = u.id AND (lm.flags & 0x4) <> 0)
  AND NOT EXISTS (SELECT 1 FROM tournament_regs t WHERE t.user_id = u.id AND (t.flags & 0x4) <> 0)
  AND NOT EXISTS (SELECT 1 FROM series_regs s WHERE s.user_id = u.id AND (s.flags & 0x4) <> 0);

UPDATE club_regs SET flags = flags & ~0x10;

-- The accounts made for the players of MWT games (include/mwt_game.php) all had one made-up address,
-- user@mafiaworldtour.com, with the daily email on - it is somebody's mailbox. They have no email now,
-- as the new ones are made: no notifications are made for an account without one.
UPDATE users SET email = '' WHERE email = 'user@mafiaworldtour.com';
