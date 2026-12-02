-- Every tournament is checked once more against the games it really played. The check used to
-- pass over a round that had taken its seating from the seatings table, on the word of the
-- version it carries - and a round whose games came from elsewhere (iMafia) kept a seating not
-- one of its games was played by. It now asks the games, and takes a played seating into the
-- seatings table when it is better than ours; see extract_seatings in seating_optimization.php.
-- Clearing the mark (TOURNAMENT_FLAG_SEATING_EXTRACTED, 0x100) is what sends them all back
-- through it.
UPDATE tournaments SET flags = flags & ~0x100 WHERE (flags & 0x100) <> 0;
