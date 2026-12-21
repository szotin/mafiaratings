-- A player who has played on the site already asks for their account: one a referee made for them, with no email,
-- that nobody could sign in to - see include/account_claim.php.
--
-- One row for each request. email is the address they gave, and the account gets it when they open the link
-- sent there (confirm_time); with Google it gets it at once, the address being confirmed already. club_id is
-- the main club of the account at the time - its managers, and the administrators, are told, and may cancel it
-- (cancel_time, canceled_by): then the account has no email and no password again. There is no time limit
-- for that, so the rows are kept.
CREATE TABLE account_claims (
  id INT(11) NOT NULL AUTO_INCREMENT,
  user_id INT(11) NOT NULL,
  email VARCHAR(256) NOT NULL,
  club_id INT(11) NULL DEFAULT NULL,
  request_time INT(11) NOT NULL,
  confirm_time INT(11) NULL DEFAULT NULL,
  cancel_time INT(11) NULL DEFAULT NULL,
  canceled_by INT(11) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY account_claim_user (user_id),
  KEY account_claim_email (email),
  KEY account_claim_club (club_id),
  KEY account_claim_canceler (canceled_by),
  CONSTRAINT account_claim_user FOREIGN KEY (user_id) REFERENCES users (id),
  CONSTRAINT account_claim_club FOREIGN KEY (club_id) REFERENCES clubs (id),
  CONSTRAINT account_claim_canceler FOREIGN KEY (canceled_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
