-- The numbers task of the seating optimizer mixes the neighbours of every seating now, each in
-- its turn, and the turn goes to the seating with the fewest runs that found nothing
-- (numbers_void_runs). Those counters are left over from the days the seat numbers were searched
-- for rather than worked out: a seating that search could not finish has thousands of them, and
-- its turn would never come.
--
-- They are brought to nought, and the runs with them by as much - so that the difference, which
-- is the second number of the version of a seating (seating_version() in include/seating.php),
-- is exactly what it was, and no round is told that a better seating is waiting for it.
UPDATE seatings SET numbers_runs = numbers_runs - numbers_void_runs, numbers_void_runs = 0 WHERE numbers_void_runs <> 0;
