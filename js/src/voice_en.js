// What the game says aloud when it is played in English - see js/src/game-voice.js. {1}, {2} are put in by
// _voiceText(). The language of these is the language of the game, not of the page, so all of them are loaded.
if (typeof _voice == "undefined") _voice = {};

_voice["en"] =
{
	speechLang: "en",

	// "1 vote", "2 votes"
	votes: function(n)
	{
		return n + (n == 1 ? " vote" : " votes");
	},

	on: "Voice is on.",
	nightStart: "Night is falling. Everybody, close your eyes.",
	mafiaWakes: "The mafia wakes up. You have one minute to arrange your kills.",
	relaxedSitting: "The mafia falls asleep. Twenty seconds of relaxed posture.",
	shootingStart: "The mafia is getting ready to shoot. The mafia is passing player number {1}.",
	shootingNext: "Number {1}.",
	shootingShow: "The mafia shows the number of the player they shoot.",
	don: "The don wakes up and looks for the sheriff.",
	sheriff: "The sheriff wakes up and looks for the mafia.",
	morning: "Good morning, town.",
	nightKill: "Player number {1} was shot tonight.",
	noKill: "Nobody was killed tonight.",
	speech: "Player number {1}.",
	speechFirst: "Player number {1}, your minute.",
	speechShort: "Player number {1}, you have 30 seconds.",
	speechMissed: "Player number {1} misses the speech.",
	lastSpeech: "Player number {1}, your last word.",
	nominated: "Accepted, number {1}.",
	votingStart: "We are going to vote. Players number {1} are nominated. In this order: {1}.",
	votingStartOne: "We are going to vote. Player number {1} is nominated.",
	revoteStart: "The voting again.",
	voteFor: "{1}. Who is for player number {1} leaving the table?",
	votesGot: "Player number {1} gets {2}.",
	votesRest: "The rest of the votes go to player number {1}.",
	votesRestCount: "The rest of the votes go to player number {1}: {2}.",
	split: "The votes are split. Players number {1} get a word to defend themselves.",
	killAll: "Who is for all the players number {1} leaving the table?",
	warning1: "Warning, number {1}.",
	warning2: "Second warning, number {1}.",
	warning3: "Third warning, number {1}.",
	warning3LoseSpeech: "Player number {1} misses the next speech.",
	warning3ShortSpeech: "The next speech of player number {1} is 30 seconds.",
	warning4: "Fourth warning. Player number {1} leaves the table.",
	techFoul1: "Technical foul, number {1}.",
	techFoul2: "Second technical foul. Player number {1} leaves the table.",
	kickOut: "Player number {1} is kicked out of the game.",
	teamKickOut: "Player number {1} is kicked out of the game. Their team loses.",
	giveUp: "Player number {1} leaves the table.",
	winCiv: "The town wins.",
	winMaf: "The mafia wins.",
	tie: "It is a draw."
};
