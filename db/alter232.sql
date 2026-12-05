-- What each version of a scoring gives points for: the matters (SCORING_FLAG_* in include/scoring.php) it looks
-- at, in the "matter" of a policy or in matter(n) of a formula. A page tells by it that a tournament gave no best
-- player, best move or auto-bonus, without reading its scoring. api/ops/scoring.php sets it whenever a version is
-- saved (get_scoring_matter_flags()), next to "functions".
--
-- -1 is "not known yet": a page shows everything then. The versions that exist are filled in by
-- fill_scoring_matters.php - SQL can not read the formulas.
ALTER TABLE scoring_versions ADD COLUMN matters INT NOT NULL DEFAULT -1 AFTER functions;
