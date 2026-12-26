<?php

require_once __DIR__ . '/db.php';

// См правила описанные в https://docs.google.com/document/d/1MTOaNVRmx0eCT-TGYAUbGy2F2WAiOcpdf0NSDsVqjCk
define('DEFAULT_RULES', '000200001000000');

// 6.3. Ротация первой речи.
// rotation
define('RULES_ROTATION', 0);
define('RULES_ROTATION_FIRST', 0); // 6.3.1. Обсуждение каждого последующего игрового дня начинается со следующего после говорившего первым на предыдущем кругу игрока. Если следующий игрок убит, слово передается следующему игроку. Например, если в первый день стол открывал игрок номер 1, а закрывал номер 10, то во второй день стол откроет игрок номер 2 (следующий за номером 1), а закроет номер 1. Если же игрок номер 1 убит ночью, стол по прежнему открывает игрок номер 2 (следующий за номером 1), а закрывает номер 10.
define('RULES_ROTATION_LAST', 1); // 6.3.2. Обсуждение начинается с игрока под таким номером, чтобы последний поговоривший был следующим по сравнению с последним поговорившим прошлым днем. Если следующий по сравнению с последним поговорившим игрок убит, то стол должен закрывать следующий по номеру игрок. Например, если в первый день стол открывал игрок номер 1, а закрывал номер 10, то во второй день стол откроет игрок номер 2, а закроет номер 1 (следующий за номером 10). Если же игрок номер 1 убит ночью, стол открывает игрок номер 3, а закрывает номер 2 (следующий живой игрок после номера 10).

// 6.7. Оставления под протокол.
// onRecord
define('RULES_ON_RECORD', 1);
define('RULES_ON_RECORD_NONE', 0); // 6.7.1. В своих речах игроки могут оставлять цвета под протокол, но это не заносится судьей в запись игры и никак не влияет на дополнительные баллы.
define('RULES_ON_RECORD_NIGHT_KILLED', 1); // 6.7.2. Игроки убитые ночью могут оставлять цвета под протокол. Эти цвета записываются судьей и влияют на дополнительные баллы в соответствии с регламентом турнира.
define('RULES_ON_RECORD_KILLED', 2); // 6.7.3. Игроки убитые ночью, либо заголосованные днем могут оставлять цвета под протокол. Эти цвета записываются судьей и влияют на дополнительные баллы в соответствии с регламентом турнира.
define('RULES_ON_RECORD_EXCEPT_SPLIT', 3); // 6.7.4. Игроки в любой своей речи, кроме речей на попиле, могут оставлять цвета под протокол. Эти цвета записываются судьей и влияют на дополнительные баллы в соответствии с регламентом турнира.
define('RULES_ON_RECORD_ALL', 4); // 6.7.5. Игроки в любой своей речи могут оставлять цвета под протокол. Эти цвета записываются судьей и влияют на дополнительные баллы в соответствии с регламентом турнира.

// 6.8. Количество оставлений под протокол.
// onRecordCount
define('RULES_ON_RECORD_COUNT', 2);
define('RULES_ON_RECORD_0', 0); // 6.8.1. 0
define('RULES_ON_RECORD_1', 1); // 6.8.2. 1
define('RULES_ON_RECORD_2', 2); // 6.8.3. 2
define('RULES_ON_RECORD_3', 3); // 6.8.4. 3
define('RULES_ON_RECORD_4', 4); // 6.8.5. 4
define('RULES_ON_RECORD_5', 5); // 6.8.6. 5
define('RULES_ON_RECORD_6', 6); // 6.8.7. 6
define('RULES_ON_RECORD_7', 7); // 6.8.8. 7
define('RULES_ON_RECORD_8', 8); // 6.8.9. 8
define('RULES_ON_RECORD_9', 9); // 6.8.10. 9

// 7.5. Отзыв кандидатуры.
// withdraw
define('RULES_WITHDRAW', 3);
define('RULES_WITHDRAW_ALLOWED', 0); // 7.5.1. Во время своей минуты игрок имеет право отозвать выставленную им кандидатуру с голосования. Отзывание игрока с голосования производится фразой в настоящем времени: "Я отзываю игрока № ...". Отзывание игрока обязательно для выставления другого игрока. Пример:
										// Игрок: выставляю игрока 1.
										// Ведущий: принято.
										// Игрок: выставляю игрока 2, выставляю игрока 3, выставляю игрока 4.
										// [ведущий молчит]
										// Игрок: отзываю игрока номер 1.
										// Ведущий: отозвано.
										// Игрок: выставляю игрока 2, выставляю игрока 3, выставляю игрока 4.
										// Ведущий: номер 3 принят (это означает, что 2 уже выставлен другими игроками).
define('RULES_WITHDRAW_AUTO', 1); // 7.5.2. Во время своей минуты игрок имеет право отозвать выставленную им кандидатуру с голосования. Отзывание игрока с голосования производится фразой в настоящем времени: "Я отзываю игрока № ...". Отзывание игрока не обязательно для выставления другого игрока. Оно происходит автоматически при следующем выставлении. Пример:
										// Игрок: выставляю игрока 1.
										// Ведущий: принято.
										// Игрок: выставляю игрока 2, выставляю игрока 3, выставляю игрока 4.
										// Ведущий: номер 4 принят
										// Игрок: отзываю игрока номер 4.
										// Ведущий: отозвано.
										// Игрок: выставляю игрока 5, выставляю игрока 6, выставляю игрока 7.
										// Ведущий: номер 6 принят (это означает, что 7 уже выставлен другими игроками).
define('RULES_WITHDRAW_NO', 2); // 7.5.3. Отозвать кандидатуру невозможно. Пример:
										// Игрок: выставляю игрока 5, 6, 7.
										// Ведущий: номер 6 принят (это означает, что 5 уже выставлен другими игроками)
										// Игрок: выставляю игрока 2, 3, 4.
										// [ведущий молчит]
										// Игрок: отзываю игрока номер 6.
										// [ведущий молчит]
										// Игрок: выставляю игрока 3, 4, 5.
										// [ведущий молчит]
										// Выставлен игрок номер 6.
												
// 7.16. Голосование в первый день.
// firstVoting
define('RULES_FIRST_DAY_VOTING', 4);
define('RULES_FIRST_DAY_VOTING_STANDARD', 0); // 7.16.1. Если в первый игровой «день» выставлена только одна кандидатура, то голосование не проводится. В течение следующих «дней» голосуется любое количество выставленных на голосование игроков.
define('RULES_FIRST_DAY_VOTING_TO_TALK', 1); // 7.16.2. Игрок победивший в голосовании в первый игровой «день» не покидает игру, а просто получает доподнительные 30 секунд, чтобы поговорить.
define('RULES_FIRST_DAY_VOTING_NO_BREAKING', 2); // 7.16.2. Если в первый игровой «день» выставлена только одна кандидатура, то голосование не проводится. Если в голосовании побеждает только один игрок, то никто не умирает, слово ему не дается, наступает ночь. В случае попила, игроки разговаривают по 30 секунд. Поднять двоих можно.
define('RULES_FIRST_DAY_VOTING_BREAKING_TO_THEMSELF', 3); // 7.16.2. Если в первый игровой «день» выставлена только одна кандидатура, то голосование не проводится. Если в голосовании победил только один игрок, то он умирает только в том случае, если проголосовал за себя сам. В остальных случаях он просто получает дополнительные 30 секунд для речи.
define('RULES_FIRST_DAY_VOTING_NO_KILLING', 4); // 7.16.5. Если в первый игровой «день» выставлена только одна кандидатура, то голосование не проводится. В первый «день» никто не может покинуть стол. Если в голосовании побеждает только один игрок, то никто не умирает, слово ему не дается, наступает ночь. В случае попила, игроки разговаривают по 30 секунд, после чего наступает ночь. Переголосования нет, поднять двоих нельзя.

// 7.18. Порядок повторного голосования после попила.
// splitOrder
define('RULES_SPLIT_ORDER', 5);
define('RULES_SPLIT_ORDER_SAME', 0); // 7.18.1. Повторное голосование после попила происходит в том же порядке, что и предыдущее.
define('RULES_SPLIT_ORDER_REVERSE', 1); // 7.18.2. Повторное голосование после попила происходит в обратном порядке по сравнению с предыдущим

// 7.21. Если в результате голосования, а затем и переголосования стол поделился между всеми игроками сидящими за столом.
// killAll
define('RULES_KILL_ALL', 6);
define('RULES_KILL_ALL_PROHIBITED', 0); // 7.21.1. Объявляется ночь. Никто не покидает стол.
define('RULES_KILL_ALL_DRAW', 1); // 7.21.2. Проводятся речи по 30 секунд и переголосование. Если результат повторяется, то проводится голосование на то, чтобы все игроки покинули стол. Если игроки голосуют за убийство всех, объявляется ничья.

// 7.22. Если за игровым столом находится четыре игрока и двое из них дважды набирают одинаковое число голосов.
// splitOnFour
define('RULES_SPLIT_ON_FOUR', 7);
define('RULES_SPLIT_ON_FOUR_ALLOWED', 0); // 7.22.1. Дальнейшее происходит как в любом другом раунде. Ведущий спрашивает кто за то, чтобы оба игрока покинули стол и если больше 50% игроков голосуют за это, оба игрока покидают стол.
define('RULES_SPLIT_ON_FOUR_PROHIBITED', 1); // 7.22.2. Дальнейшее голосование не проводится. Судья объявляет “Наступает ночь”. Никто не покидает игровой стол.

// 7.23. Если за столом девять игроков и трое из них дважды набирают одинаковое число голосов.
// splitOnNine
define('RULES_SPLIT_ON_NINE', 8);
define('RULES_SPLIT_ON_NINE_YES', 0); // 7.23.1. Если за столом девять игроков и трое из них дважды набирают одинаковое число голосов, дальше всё происходит как в любом другом раунде. Судья спрашивает кто за то, чтобы все три игрока покинули стол и если больше 4 игроков голосуют за это, оба игрока покидают стол.
define('RULES_SPLIT_ON_NINE_NO', 1); // 7.23.2. Если за столом девять игроков и трое из них дважды набирают одинаковое число голосов, дальнейшее голосование не проводится. Судья объявляет «Наступает ночь». Никто не покидает игровой стол.
define('RULES_SPLIT_ON_NINE_AFTER1', 2); // 7.23.2. Если за столом девять игроков и трое из них дважды набирают одинаковое число голосов, дальнейшее голосование не проводится. Судья объявляет «Наступает ночь». Никто не покидает игровой стол.

// 8.17. Игрок, "убитый" в первую ночь.
// legacy
define('RULES_LEGACY', 9);
define('RULES_LEGACY_FIRST', 0); // 8.17.1. Имеет право на завещание, или "лучший ход". В своей заключительной речи он может назвать трех игроков которых считает мафией. Если он угадает двух, или трех из них, то может получить дополнительные баллы в соответствии с регламентом турнира. Игрок не имеет права на “завещание” если по результату голосования в первый день игру покинули 2 или большее количество игроков. 
define('RULES_LEGACY_NO', 1); // 8.17.2. Может назвать тройку черных, однако она никак не будет зафиксирована Судьей и не повлияет на результаты турнира..

// 8.19. Когда игра заканчивается.
// gameEndSpeech
define('RULES_GAME_END_SPEECH', 10);
define('RULES_GAME_END_SPEECH_YES', 0); // 8.19.1. Судья предоставляет заключительную минуту последнему убитому игроку, кроме случаев когда последний убитый игрок был убит замечаниями или удален с игрового стола. И только по окончании заключительной минуты останавливает игру и объявляет победу той или иной команды. При этом замечания и удаления полученные во время последней речи не могут изменить результат игры. Если, например, последний оставшийся мафиози в момент заключительной речи убитого игрока получает четвертое замечание и удаляется из игры, Судья все равно объявляет победу мафии.
define('RULES_GAME_END_SPEECH_NO', 1); // 8.19.2. Судья не предоставляет последнего слова, а просто объявляет победу той или иной команды.

// 9.5. Наказание за три замечания.
// threeFouls
define('RULES_3_WARNINGS', 11);
define('RULES_3_WARNINGS_LOSE_SPEECH', 0); // 9.5.1. При получении трёх фолов игрок лишается права слова в свою ближайшую минуту. За исключением случаев, когда это его последнее слово или оправдательное слово при переголосовании. Игрок лишается слова один раз. В последующие дни игрок получит слово. У игрока получившего три фола остается право выставить кандидатуру на голосование. Когда за столом остается три или четыре игрока, игроку получившему три фола предоставляется «укороченная» речь 30 секунд. Если игрок с тремя фолами попал в ситуацию переголосования, то он имеет право слова. Он пропустит свое слово в последующие дни.
define('RULES_3_WARNINGS_SHORT_SPEECH', 1); // 9.5.2. При получении трёх фолов речь игрока в ближайшую минуту сокращается до 30 секунд. Речь сокращается один раз. В последующие дни игрок получит полные 30 секунд.
define('RULES_3_WARNINGS_NO', 2); // 9.5.3. При получении трёх фолов игрока не получает никакого наказания.

// 9.6. Наказание за три замечания.
// threeFouls
define('RULES_TECH_FAUL', 12);
define('RULES_TECH_FAUL_NO', 0); // 9.6.1. В этой версии правил технических фолов нет.
define('RULES_TECH_FAUL_YES', 1); // 9.6.2. За повышенные эмоции, споры с судьей, стуки по столу отвлекающие от игры, а также грубые высказывания в адрес других игроков, судья может дать технический фол. Технические фолы считаются отдельно от основных. За два технических фола игрок получает удаление.

// 1.5. Победа мафии. It is the last in the code because it was added last, but it is shown first - see get_rule_options_order().
// blackWin
define('RULES_BLACK_WIN', 13);
define('RULES_BLACK_WIN_EQUAL', 0); // 1.5.1. Победа «чёрной» команды наступает в случае, когда за игровым столом остается равное количество игроков обеих команд или количество «черных» игроков больше, чем «красных».
define('RULES_BLACK_WIN_BEFORE_NIGHT', 1); // 1.5.2. То же самое, и кроме того «чёрные» побеждают, когда наступает ночь, а «красных» за столом на одного больше, чем «чёрных». Например, при восьми игроках заголосовали «красного» и осталось три «чёрных» против четырёх «красных». Стрелять уже не нужно - игра заканчивается.

// 8.3. Ночная стрельба. It was in the code once and went in 390a8012, when it made no difference to the game
// played; it is back since the game counts the night aloud - see js/src/game-voice.js.
// shooting
define('RULES_SHOOTING', 14);
define('RULES_SHOOTING_ALL_TEN', 0); // 8.3.1. Судья объявляет: «Мафия выходит на охоту». Далее Судья объявляет номера игроков от 1 до 10.
define('RULES_SHOOTING_ALIVE_ONLY', 1); // 8.3.2. Судья объявляет: «Мафия выходит на охоту». Далее Судья объявляет по порядку только номера игроков, сидящих за столом.
define('RULES_SHOOTING_SHOW', 2); // 8.3.3. Судья объявляет: «Мафия показывает номер игрока, в которого стреляет». Номера не объявляются: мафия показывает Судье номер жестом.

define('RULE_OPTIONS_COUNT', 15);

define('RULE_OPTION_NAME', 0);
define('RULE_OPTION_VALUES', 1);
define('RULE_OPTION_PARAGRAPH', 2);
define('RULE_OPTION_ITEM', 3);
define('RULE_OPTION_IMPORTANCE', 4);

define('RULE_PARAGRAPH_NAME', 0);
define('RULE_PARAGRAPH_ITEMS', 1);

define('RULE_ITEM_INDEX', 0);
define('RULE_ITEM_NAME', 1);
define('RULE_ITEM_OPTIONS', 2);
define('RULE_ITEM_OPTIONS_SHORT', 3);

$_rules_options = array(
	array('rotation', array('first', 'last'), 5, 2, false),
	array('onRecord', array('no', 'night-killed', 'killed', 'except-split', 'all'), 5, 6, false),
	array('onRecordCount', array(0, 1, 2, 3, 4, 5, 6, 7, 8, 9), 5, 7, false),
	array('withdraw', array('allowed', 'auto', 'no'), 6, 4, false),
	array('firstVoting', array('standard', 'to-talk', 'no-break', 'self-break', 'no-kill'), 6, 15, false),
	array('splitOrder', array('same', 'reverse'), 6, 17, false),
	array('killAll', array('no', 'draw'), 6, 20, false),
	array('splitOnFour', array(true, false), 6, 21, true),
	array('splitOnNine', array('yes', 'no', 'after1'), 6, 22, true),
	array('legacy', array(true, false), 7, 16, false),
	array('gameEndSpeech', array(true, false), 7, 18, false),
	array('threeFouls', array('lose-speech', 'short-speech', 'no'), 8, 4, false),
	array('techFouls', array('no', 'yes'), 8, 5, false),
	array('blackWin', array('equal', 'before-night'), 0, 4, false),
	array('shooting', array('all', 'alive', 'show'), 7, 2, false),
);

// The numbers of the options above in the order of the rules they are in: by paragraph, then by item.
// The number of an option is its place in the rules code, and a new option goes to the end of the code
// so that the codes already given out keep their meaning. Wherever the options are shown one after
// another, they are shown in this order.
function get_rule_options_order()
{
	global $_rules_options;

	$order = range(0, RULE_OPTIONS_COUNT - 1);
	usort($order, function($a, $b) use ($_rules_options)
	{
		$pa = $_rules_options[$a][RULE_OPTION_PARAGRAPH];
		$pb = $_rules_options[$b][RULE_OPTION_PARAGRAPH];
		if ($pa != $pb)
		{
			return $pa - $pb;
		}
		return $_rules_options[$a][RULE_OPTION_ITEM] - $_rules_options[$b][RULE_OPTION_ITEM];
	});
	return $order;
}

function is_valid_rules_code($rules_code)
{
	global $_rules_options;
	
	if (strlen($rules_code) != RULE_OPTIONS_COUNT)
	{
		return false;
	}
	
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		if (!is_numeric(substr($rules_code, $i, 1)))
		{
			return false;
		}
	}
	return true;
}

function upgrade_rules_code($rules_code)
{
	if (is_string($rules_code))
	{
		if (strlen($rules_code) == 29)
		{
			$rules_code = substr($rules_code, 0, 20);
			$rules_code = substr($rules_code, 0, 17) . substr($rules_code, 19);
			$rules_code = substr($rules_code, 0, 12) . substr($rules_code, 15);
			$rules_code = substr($rules_code, 0, 9) . substr($rules_code, 10);
			$rules_code = substr($rules_code, 0, 6) . substr($rules_code, 8);
			$rules_code = substr($rules_code, 0, 4) . substr($rules_code, 5);
			$rules_code = substr($rules_code, 0, 1) . substr($rules_code, 3);
			
			$rules_code = substr($rules_code, 0, 2) . '00' . substr($rules_code, 2);
			$rules_code = substr($rules_code, 0, 6) . '0' . substr($rules_code, 6);
			$rules_code = substr($rules_code, 0, 9) . '0' . substr($rules_code, 9);
		}
		
		if (strlen($rules_code) == 12)
		{
			$rules_code = substr($rules_code, 0, 11) . '00' . substr($rules_code, 11);
			// The last of those 14 was antimonster, which is gone - see ca8fb69c. A code of 14 is not
			// cut on its own any more: 14 is the code with blackWin last. Every code of 14 with
			// antimonster in it was upgraded in the database back then, and every code of 13 was made
			// 14 when blackWin came, by update_rules.php - it is in the history of the repository.
			$rules_code = substr($rules_code, 0, -1);
		}

		if (strlen($rules_code) == 13)
		{
			// blackWin is added at the end. It is 0 - the black win at equal numbers only, as before.
			$rules_code .= '0';
		}

		if (strlen($rules_code) == 14)
		{
			// shooting is added at the end. It is 0 - the numbers from 1 to 10 every night.
			$rules_code .= '0';
		}
	}
	return $rules_code;
}

function check_rules_code($rules_code)
{
	$rules_code = upgrade_rules_code($rules_code);
	
	if (!is_valid_rules_code($rules_code))
	{
		throw new Exc(get_label('Invalid rules code "[0]".', $rules_code));
	}
	return $rules_code;
}


function rules_code_from_object($obj)
{
	global $_rules_options;
	
	if (isset($obj->code))
	{
		return $obj->id;
	}
	
	$rules = '';
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		$rule = $_rules_options[$i];
		$name = $rule[RULE_OPTION_NAME];
		if (isset($obj->$name))
		{
			$options = $rule[RULE_OPTION_VALUES];
			for ($j = sizeof($options) - 1; $j > 0; --$j)
			{
				if ($options[$j] == $obj->$name)
				{
					break;
				}
			}
			$rules .= $j;
		}
	}
	return $rules;
}

function rules_code_to_object($rules_code, $detailed = false)
{
	global $_rules_options;
	
	$rules_code = check_rules_code($rules_code);
	$min_index = $detailed ? 0 : 1;
	$obj = new stdClass();
	$obj->code = $rules_code;
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		$rule = $_rules_options[$i];
		$name = $rule[RULE_OPTION_NAME];
		$values = $rule[RULE_OPTION_VALUES];
		$c = (int)substr($rules_code, $i, 1);
		if ($c >= $min_index && $c < sizeof($values))
		{
			$obj->$name = $values[$c];
		}
	}
	return $obj;
}
	
function rules_code_from_json($json)
{
	return rules_code_from_object(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
}

function rules_code_to_json($rules_code)
{
	return json_encode(rules_code_to_object($rules_code));
}

function get_rule($rules_code, $rule_index)
{
	return (int)substr($rules_code, $rule_index, 1);
}
	
function set_rule($rules_code, $rule_index, $rule)
{
	if ($rule < 0 || $rule > 9)
	{
		$rule = 0;
	}
	return substr($rules_code, 0, $rule_index) . $rule . substr($rules_code, $rule_index + 1);
}

function is_rule_allowed($rules_filter, $rule_num, $rule_value)
{
	global $_rules_options;
	
	if ($rules_filter == null)
	{
		return true;
	}
	
	if (is_string($rules_filter))
	{
		$rules_filter = json_decode($rules_filter);
	}
	
	$rule = $_rules_options[$rule_num];
	$rule_name = $rule[RULE_OPTION_NAME];
	if (!isset($rules_filter->$rule_name))
	{
		return true;
	}
	
	$allowed_rules = $rules_filter->$rule_name;
	// A rule either names the one option it allows or lists the options it allows, and a list
	// that names none of them allows all of them. Only the list can be counted. PHP 7 counted a
	// single value as one and said so in a warning that nobody was reading; PHP 8 throws, and
	// since a TypeError is not an Exception nothing on the way out caught it - so the rulebook
	// of a league or a series whose filter names single values broke off at the first rule that
	// asked this question, taking the footer of the page with it. The footer is where the dialog
	// lives, which is why the editor button on those pages did nothing either.
	// are_rules_configurable() below asks the same thing the same way.
	if (is_array($allowed_rules) && count($allowed_rules) <= 0)
	{
		return true;
	}
	
	$rule_value_name = $rule[RULE_OPTION_VALUES][$rule_value];
	if (is_array($allowed_rules))
	{
		foreach ($allowed_rules as $option)
		{
			if ($option == $rule_value_name)
			{
				return true;
			}
		}
	}
	else
	{
		return $allowed_rules == $rule_value_name;
	}
	return false;
}

// return the closest rules_code that matches the filter
function correct_rules($rules_code, $rules_filter)
{
	global $_rules_options;
	
	if (is_string($rules_filter))
	{
		$rules_filter = json_decode($rules_filter);
	}
	$rules_code = upgrade_rules_code($rules_code);
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		$rule = $_rules_options[$i];
		if (!is_rule_allowed($rules_filter, $i, get_rule($rules_code, $i)))
		{
			$options = $rule[RULE_OPTION_VALUES];
			for ($j = 0; $j < count($options); ++$j)
			{
				if (is_rule_allowed($rules_filter, $i, $j))
				{
					$rules_code = set_rule($rules_code, $i, $j);
					break;
				}
			}
		}
	}
	return $rules_code;
}

function are_rules_allowed($rules_code, $rules_filter)
{
	global $_rules_options;
	
	if (is_string($rules_filter))
	{
		$rules_filter = json_decode($rules_filter);
	}
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		$rule = $_rules_options[$i];
		if (!is_rule_allowed($rules_filter, $i, get_rule($rules_code, $i)))
		{
			return false;
		}
	}
	return true;
}

function are_rules_configurable($rules_filter)
{
	global $_rules_options;
	
	if (is_string($rules_filter))
	{
		$rules_filter = json_decode($rules_filter);
	}
	for ($i = 0; $i < RULE_OPTIONS_COUNT; ++$i)
	{
		$rule = $_rules_options[$i];
		$rule_name = $rule[RULE_OPTION_NAME];
		if (!isset($rules_filter->$rule_name))
		{
			return true;
		}
		
		$allowed_rules = $rules_filter->$rule_name;
		if (is_array($allowed_rules) && count($allowed_rules) != 1)
		{
			return true;
		}
	}
	return false;
}

function api_rules_help($rules_param, $show_code_param = false)
{
	global $_rules_options;
	
	$rules = include '../../include/languages/en/rules.php';
	if ($show_code_param)
	{
		$rules_param->sub_param('code', 'Rules code in the form "' . DEFAULT_RULES . '". It uniquiely identifies the rules. It is guaranteed that games/events/tournaments/clubs with the same code are using the same rules.');
	}
	foreach (get_rule_options_order() as $i)
	{
		$rule_option = $_rules_options[$i];
		$rule_option_name = $rule_option[RULE_OPTION_NAME];
		$rule_options = $rule_option[RULE_OPTION_VALUES];
		$rule_option_paragraph = $rule_option[RULE_OPTION_PARAGRAPH];
		$rule_option_item = $rule_option[RULE_OPTION_ITEM];
		
		$rule = $rules[$rule_option_paragraph][RULE_PARAGRAPH_ITEMS][$rule_option_item];
		$rule_name = $rule[RULE_ITEM_NAME];
		$rule_descriptions = $rule[RULE_ITEM_OPTIONS_SHORT];
		
		$description = $rule_name . '. Values:<small><dl>';
		for ($j = 0; $j < count($rule_options); ++$j)
		{
			$option = $rule_options[$j];
			if (is_string($option))
			{
				$option = '"' . $option . '"';
			}
			else if (is_bool($option))
			{
				if ($option)
				{
					$option = 'true';
				}
				else
				{
					$option = 'false';
				}
			}
			
			if (!isset($rule_descriptions[$j]))
			{
				$description .= '<b><dt>' . $option . '</dt><dd>Not set in rules_options.php</dd></b>';
			}
			else
			{
				$description .= '<dt>' . $option . '</dt><dd>' . $rule_descriptions[$j] . '</dd>';
			}
		}
		$description .= '</dl></small>';
		$rules_param->sub_param($rule_option_name, $description, $rule_options[0]);
	}
}

function api_rules_filter_help($rules_param)
{
	global $_rules_options;
	
	$rules = include '../../include/languages/en/rules.php';
	foreach (get_rule_options_order() as $i)
	{
		$rule_option = $_rules_options[$i];
		$rule_option_name = $rule_option[RULE_OPTION_NAME];
		$rule_options = $rule_option[RULE_OPTION_VALUES];
		$rule_option_paragraph = $rule_option[RULE_OPTION_PARAGRAPH];
		$rule_option_item = $rule_option[RULE_OPTION_ITEM];
		
		$rule = $rules[$rule_option_paragraph][RULE_PARAGRAPH_ITEMS][$rule_option_item];
		$rule_name = $rule[RULE_ITEM_NAME];
		$rule_descriptions = $rule[RULE_ITEM_OPTIONS_SHORT];
		
		$description = $rule_name . '. An array of strings or a single string. When string is specified this rule is allowed. Possible values:<small><dl>';
		for ($j = 0; $j < count($rule_options); ++$j)
		{
			$option = $rule_options[$j];
			if (is_string($option))
			{
				$option = '"' . $option . '"';
			}
			else if (is_bool($option))
			{
				if ($option)
				{
					$option = 'true';
				}
				else
				{
					$option = 'false';
				}
			}
			
			if (!isset($rule_descriptions[$j]))
			{
				$description .= '<b><dt>' . $option . '</dt><dd>Not set in rules_options.php</dd></b>';
			}
			else
			{
				$description .= '<dt>' . $option . '</dt><dd>' . $rule_descriptions[$j] . '</dd>';
			}
		}
		$description .= '</dl></small>';
		$rules_param->sub_param($rule_option_name, $description, 'all options are allowed.');
	}
}

define('RULES_VIEW_FULL', 0);
define('RULES_VIEW_SHORT', 1);
define('RULES_VIEW_SHORTEST', 2);

function show_rules($rules_code, $view)
{
	global $_lang, $_rules_options;
	
	$rules = include __DIR__ . '/languages/' . get_lang_code($_lang) . '/rules.php'; // from form/ too
	echo '<big><table class="bordered light rules-view" width="100%">'; // rules-view: see site.css, for a dialog
	if ($view <= RULES_VIEW_FULL)
	{
		for ($i = 0; $i < count($rules); ++$i)
		{
			$paragraph = $rules[$i];
			$items = $paragraph[RULE_PARAGRAPH_ITEMS];
			echo '<tr><td class="darker"><b>' . ($i + 1) . '. ' . $paragraph[RULE_PARAGRAPH_NAME] . '</b></td></tr><tr><td>';
			for ($j = 0; $j < count($items); ++$j)
			{
				$item = $items[$j];
				if (!is_string($item))
				{
					$index = $item[RULE_ITEM_INDEX];
					if (is_string($rules_code))
					{
						$rule_value = get_rule($rules_code, $index);
						$item = $item[RULE_ITEM_OPTIONS][$rule_value];
					}
					else
					{
						$options = $item[RULE_ITEM_OPTIONS];
						$count = count($options);
						$rule_value = 0;
						if ($rules_code != NULL)
						{
							$count = 0;
							for ($k = 0; $k < count($options); ++$k)
							{
								if (is_rule_allowed($rules_code, $index, $k))
								{
									++$count;
									$rule_value = $k;
								}
							}
						}
						
						$remainin_width = 100;
						$width = floor(100 / $count);
						if ($count == 1)
						{
							$item = $item[RULE_ITEM_OPTIONS][$rule_value];
						}
						else
						{
							$item = '<table class="bordered lighter" width="100%"><tr class="dark"><td colspan="' . count($options) . '">' . get_label('One of') . ':</td></tr><tr valign="top">';
							for ($k = 1; $k < count($options); ++$k)
							{
								if (is_rule_allowed($rules_code, $index, $k - 1))
								{
									$item .= '<td width="' . $width . '%">' . $options[$k-1] . '</td>';
									$remainin_width -= $width;
								}
							}
							if (is_rule_allowed($rules_code, $index, $k - 1))
							{
								$item .= '<td width="' . $remainin_width . '%">' . $options[$k-1] . '</td>';
							}
							$item .= '</tr></table>';
						}
					}
				}
				echo '<p>' . ($i + 1) . '.' . ($j + 1) . '. ' . $item . '</p>';
			}
			echo '</tr></td>';
		}
	}
	else
	{
		foreach (get_rule_options_order() as $i)
		{
			$option = $_rules_options[$i];
			$paragraph_index = $option[RULE_OPTION_PARAGRAPH];
			$item_index = $option[RULE_OPTION_ITEM];
			$item = $rules[$paragraph_index][RULE_PARAGRAPH_ITEMS][$item_index];
			if (is_string($rules_code))
			{
				$rule_value = get_rule($rules_code, $i);
				if ($view >= RULES_VIEW_SHORTEST && $rule_value <= 0 && !$option[RULE_OPTION_IMPORTANCE])
				{
					continue;
				}
				
				echo '<tr><td class="dark"><b>' . ($paragraph_index + 1) . '.' . ($item_index + 1) . '. ' . $item[RULE_ITEM_NAME] . '</b></td></tr><tr><td><p>' . $item[RULE_ITEM_OPTIONS_SHORT][$rule_value] . '</p></td></tr>';
			}
			else
			{
				$options = $item[RULE_ITEM_OPTIONS_SHORT];
				$count = count($options);
				$rule_value = 0;
				if ($rules_code != NULL)
				{
					$count = 0;
					for ($k = 0; $k < count($options); ++$k)
					{
						if (is_rule_allowed($rules_code, $i, $k))
						{
							++$count;
							$rule_value = $k;
						}
					}
				}
				
				
				$remainin_width = 100;
				$width = floor(100 / $count);
				echo '<tr class="dark"><td><b>' . ($paragraph_index + 1) . '.' . ($item_index + 1) . '. ' . $item[RULE_ITEM_NAME] . '</b><p><table class="bordered light" width="100%"><tr valign="top" align="center">';
				for ($k = 1; $k < count($options); ++$k)
				{
					if (is_rule_allowed($rules_code, $i, $k - 1))
					{
						echo '<td width="' . $width . '%"><p>' . $options[$k-1] . '</p></td>';
						$remainin_width -= $width;
					}
				}
				if (is_rule_allowed($rules_code, $i, $k - 1))
				{
					echo '<td width="' . $remainin_width . '%"><p>' . $options[$k-1] . '</p></td>';
				}
				echo '</tr></table></p></td></tr>';
			}
		}
	}
	echo '</table></big>';
}

// rules.flags: named rules that are not to be picked any more. What is played by them goes on
// being played by them, and a select that has them keeps them among its choices, but no list
// offers them for anything new - see get_available_rules(). The default rules of a club, of a
// league and of the site can not be deprecated. See db/alter227.sql.
define('RULES_FLAG_DEPRECATED', 1);

// The default rules of the site - the rules a new club starts from, and the rules the filters
// of the leagues are put over where there is no club. They are the rules of the site that have
// no name, see db/alter212.sql.
function get_site_rules()
{
	$query = new DbQuery('SELECT rules FROM rules WHERE club_id IS NULL AND league_id IS NULL AND name_id IS NULL');
	if ($row = $query->next())
	{
		return upgrade_rules_code($row[0]);
	}
	return DEFAULT_RULES;
}

function _rules_choice($id, $name, $rules)
{
	$r = new stdClass();
	$r->id = $id;
	$r->name = $name;
	$r->rules = $rules;
	return $r;
}

function _sort_rules_choices(&$choices)
{
	usort($choices, function($a, $b)
	{
		return strcmp(mb_strtolower($a->name, 'UTF-8'), mb_strtolower($b->name, 'UTF-8'));
	});
}

/*  The rules a club can play by, in the order they are offered. Each is an object with the rules
    code in ->rules, what it is called in ->name, and in ->id where it comes from: 'club' for the
    default rules of the club, 'r<id>' for a row of the table rules, 'l<id>' for the default rules
    of a league.

    1. The default rules of the club, called by the name of the club.
    2. The other rules of the club, "club: name", and the rules of the site, together, by name.
       The default rules of the site are called by the name of the site.
    3. Then, together and by name: the default rules of each league the club belongs to, called
       by the name of the league; the other rules of those leagues, "league: name"; and the
       default rules of the global leagues it does not belong to. The other rules of a global
       league are for its own clubs only.

    The rules of a league are a filter rather than rules, so what is offered for one is the
    default rules of the club put through it: what the filter allows stays as the club has it,
    the rest is the first option the filter allows - see correct_rules(). Without a club the
    filters are put over the default rules of the site, and there is no first entry.

    Deprecated rules - RULES_FLAG_DEPRECATED - are left out, unless they come out as $current_code,
    the code of what is being edited: then they stay where they would have been, marked as
    deprecated, so that what is played by them can keep them. What is played by is only the code,
    so that is what tells. */
function get_available_rules($club_id = null, $club_name = null, $club_rules = null, $current_code = null)
{
	global $_lang;

	if ($current_code != null)
	{
		$current_code = upgrade_rules_code($current_code);
	}
	$keep = function($flags, $code, &$name) use ($current_code)
	{
		if (((int)$flags & RULES_FLAG_DEPRECATED) == 0)
		{
			return true;
		}
		if ($current_code == null || $code != $current_code)
		{
			return false;
		}
		$name = get_label('[0] (deprecated)', $name);
		return true;
	};

	if ($club_id != null && ($club_name == null || $club_rules == null))
	{
		list($club_name, $club_rules) = Db::record(get_label('club'), 'SELECT n.name, c.rules FROM clubs c JOIN names n ON n.id = c.name_id AND (n.langs & '.$_lang.') <> 0 WHERE c.id = ?', $club_id);
	}
	$base = $club_id != null ? upgrade_rules_code($club_rules) : get_site_rules();

	$top = array();
	if ($club_id != null)
	{
		$top[] = _rules_choice('club', $club_name, $base);
	}

	$own = array();
	if ($club_id != null)
	{
		$query = new DbQuery('SELECT r.id, n.name, r.rules, r.club_id, r.flags FROM rules r LEFT OUTER JOIN names n ON n.id = r.name_id AND (n.langs & '.$_lang.') <> 0 WHERE r.league_id IS NULL AND (r.club_id = ? OR r.club_id IS NULL)', $club_id);
	}
	else
	{
		$query = new DbQuery('SELECT r.id, n.name, r.rules, r.club_id, r.flags FROM rules r LEFT OUTER JOIN names n ON n.id = r.name_id AND (n.langs & '.$_lang.') <> 0 WHERE r.league_id IS NULL AND r.club_id IS NULL');
	}
	while ($row = $query->next())
	{
		list($id, $name, $rules, $owner_id, $flags) = $row;
		if ($owner_id != null)
		{
			$name = $club_name . ': ' . $name;
		}
		else if ($name == '')
		{
			$name = PRODUCT_NAME;
		}
		$rules = upgrade_rules_code($rules);
		if ($keep($flags, $rules, $name))
		{
			$own[] = _rules_choice('r' . $id, $name, $rules);
		}
	}
	_sort_rules_choices($own);

	$others = array();
	if ($club_id != null)
	{
		$query = new DbQuery(
			'SELECT l.id, nl.name, l.rules FROM leagues l' .
			' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' LEFT OUTER JOIN league_clubs lc ON lc.league_id = l.id AND lc.club_id = ?' .
			' WHERE lc.club_id IS NOT NULL OR (l.flags & ' . LEAGUE_FLAG_GLOBAL . ') <> 0', $club_id);
	}
	else
	{
		$query = new DbQuery('SELECT l.id, n.name, l.rules FROM leagues l JOIN names n ON n.id = l.name_id AND (n.langs & '.$_lang.') <> 0 WHERE (l.flags & ' . LEAGUE_FLAG_GLOBAL . ') <> 0');
	}
	while ($row = $query->next())
	{
		list($id, $name, $filter) = $row;
		$others[] = _rules_choice('l' . $id, $name, correct_rules($base, $filter));
	}
	if ($club_id != null)
	{
		$query = new DbQuery(
			'SELECT r.id, nl.name, nr.name, r.rules, r.flags FROM rules r' .
			' JOIN names nr ON nr.id = r.name_id AND (nr.langs & '.$_lang.') <> 0' .
			' JOIN leagues l ON l.id = r.league_id' .
			' JOIN names nl ON nl.id = l.name_id AND (nl.langs & '.$_lang.') <> 0' .
			' JOIN league_clubs lc ON lc.league_id = r.league_id' .
			' WHERE lc.club_id = ?', $club_id);
		while ($row = $query->next())
		{
			list($id, $league_name, $name, $filter, $flags) = $row;
			$name = $league_name . ': ' . $name;
			$rules = correct_rules($base, $filter);
			if ($keep($flags, $rules, $name))
			{
				$others[] = _rules_choice('r' . $id, $name, $rules);
			}
		}
	}
	_sort_rules_choices($others);

	return array_merge($top, $own, $others);
}

/*  The choices of get_available_rules() for a select of the rules something is played by. Rules
    that come out the same - a league filter that changes nothing in the rules of the club, say -
    are one choice, named after all of them: what is played by is only the code, so a select can
    not tell them apart, and picking one of their names would say it is those rules and not the
    others. The choice stands where the first of them stood. */
function merge_same_rules($choices)
{
	$merged = array();
	foreach ($choices as $c)
	{
		$key = 'c' . $c->rules;
		if (isset($merged[$key]))
		{
			$merged[$key]->name .= ', ' . $c->name;
		}
		else
		{
			$merged[$key] = clone $c;
		}
	}
	return array_values($merged);
}

/*  A rules filter as an editor sends it, turned back into what is stored. The dialog posts the
    filter as form parameters, so what arrives is an array of strings where the filter holds
    true and false, and those two have to be read back as themselves before the whole thing is
    written down again. A filter that arrives already written down is left alone. */
function rules_filter_to_json($rules)
{
	if (is_string($rules))
	{
		return $rules;
	}
	
	foreach ($rules as $rule => $values)
	{
		if (is_string($values))
		{
			switch (strtolower($values))
			{
				case 'true':
					$rules[$rule] = true;
					break;
				case 'false':
					$rules[$rule] = false;
					break;
			}
		}
		else
		{
			for ($i = 0; $i < count($values); ++$i)
			{
				switch (strtolower($values[$i]))
				{
					case 'true':
						$values[$i] = true;
						break;
					case 'false':
						$values[$i] = false;
						break;
				}
			}
		}
	}
	
	return json_encode($rules);
}

/*  The editor of a rules filter: which of the options of each rule the games under a league or
    a series may be played by. The two keep the same thing in the same shape, so one form edits
    both - what differs is only where the filter is read from and where it is sent, and that is
    handed in rather than written here. A club keeps a rules code instead of a filter, and a
    code is picked rather than filtered, so this is not the form for one - see form/rules_edit.php.

    $rules is the filter as it stands in the database, which is already JSON and goes to the
    page as it is. $api and $params say where the dialog posts what it has: the filter itself is
    added to the parameters under the name every one of those operations calls it by. */
// $names is null for a filter that has no name of its own - the filter of a league or of a series.
// For named rules of a league it is their Names (include/names.php), shown in the name control above
// the filter and sent as "name" and "name_xx" along with it.
function show_rules_filter_form($rules, $api, $params, $names = null)
{
	global $_lang, $_rules_options;
?>
	<script>
	var rules = <?php echo $rules; ?>;
	function commit(onSuccess)
	{
		var params = <?php echo json_encode($params); ?>;
		params.rules = rules;
<?php if (!is_null($names)) { ?>
		nameControl.fillRequest(params);
<?php } ?>
		json.post(<?php echo json_encode($api); ?>, params, onSuccess);
	}
	</script>
<?php
	echo '<table class="transp" width="100%">';
	if (!is_null($names))
	{
		echo '<tr><td><p>' . get_label('Rules name') . ':</p>';
		Names::show_control($names);
		echo '</td></tr>';
	}
	echo '<tr><td><span id="form-rules"></span></td></tr>';
	
	echo '</table><script>';
	
	$labels = include __DIR__ . '/languages/' . get_lang_code($_lang) . '/rules.php';
	$rules_array = array();
	// A filter names the options it allows, so here the place of an option in rulesOptions is only where it is shown.
	foreach (get_rule_options_order() as $i)
	{
		$option = $_rules_options[$i];
		$paragraph = $option[RULE_OPTION_PARAGRAPH];
		$item = $option[RULE_OPTION_ITEM];
		$rule = $labels[$paragraph][RULE_PARAGRAPH_ITEMS][$item];
		$rules_array[] = array($rule[RULE_ITEM_NAME], ($paragraph + 1) . '.' . ($item + 1), $rule[RULE_ITEM_OPTIONS], $rule[RULE_ITEM_OPTIONS_SHORT], $option[RULE_OPTION_NAME], $option[RULE_OPTION_VALUES]);
	}
	echo "\nvar rulesOptions = " . json_encode($rules_array) . ";\n";
	
?>	

	function isRuleAllowed(ruleNum, value)
	{
		var ruleName = rulesOptions[ruleNum][4];
		var ruleValue = rulesOptions[ruleNum][5][value];
		var rule = rules[ruleName];
		if (typeof rule == "object")
		{
			for (var i = 0; i < rule.length; ++i)
				if (rule[i] == ruleValue)
					return true;
			return rule.length <= 0;
		}
		return typeof rule == "undefined" || rule == ruleValue;
	}
	
	function setRule(ruleNum, value)
	{
		var ruleName = rulesOptions[ruleNum][4];
		var allValues = rulesOptions[ruleNum][5];
		var ruleValue = allValues[value];
		var rule = rules[ruleName];
		if ($("#option" + value).attr("checked"))
		{
			if (typeof rule == "string" || typeof rule == "boolean")
			{
				if (rule != ruleValue)
				{
					rule = [rule, ruleValue];
				}
			}
			else if (typeof rule != "undefined")
			{
				for (var i = 0; i < rule.length; ++i)
				{
					if (rule[i] == ruleValue)
					{
						showRule(ruleNum);
						return;
					}
				}
				rule.push(ruleValue);
			}
			
			if (rule.length == allValues.length)
			{
				rule = null;
			}
		}
		else if (typeof rule != "string" && typeof rule != "boolean")
		{
			if (typeof rule == "undefined")
			{
				rule = [];
				for (var i = 0; i < allValues.length; ++i)
				{
					if (i != value)
					{
						rule.push(allValues[i]);
					}
				}
			}
			else
			{
				if (rule.length == 0)
				{
					for (var i = 0; i < allValues.length; ++i)
					{
						if (i != value)
						{
							rule.push(allValues[i]);
						}
					}
				}
				else for (var i = 0; i < rule.length; ++i)
				{
					if (rule[i] == ruleValue)
					{
						rule.splice(i, 1);
						break;
					}
				}
			}
			
			if (rule.length == 1)
			{
				rule = rule[0];
			}
		}
		
		if (rule != null)
		{
			rules[ruleName] = rule;
		}
		else
		{
			delete rules[ruleName];
		}
		showRule(ruleNum);
	}
		
	function showRule(ruleNum)
	{
		var op = rulesOptions[ruleNum];
		var ops = op[3];
		var html = '<table class="bordered" width="100%"><tr class="bordered"><td class="bordered" width="300" valign="top" style="vertical-align: top">';
		for (i = 0; i < rulesOptions.length; ++i)
		{
			if (i == ruleNum)
			{
				html += '<p><strong>' + rulesOptions[i][1] + ". " + rulesOptions[i][0] + "</strong></p>";
			}
			else
			{
				html += '<p><a href="javascript:showRule(' + i + ')"> ' + rulesOptions[i][1] + ". " + rulesOptions[i][0] + "</a></p>";
			}
		}
		
		html += '</td><td valign="top" style="vertical-align: top"><table width="100%"><tr><td align="left" width="32">';
		if (ruleNum > 0)
		{
			html += '<button class="icon" onclick="showRule(' + (ruleNum - 1) + ')">' + siteIcon('chev-l') + '</button>';
		}
		html += '</td><td><b>' + op[1] + ". " + op[0] + '</b></td><td align="right">';
		if (ruleNum < rulesOptions.length - 1)
		{
			html += '<button class="icon" onclick="showRule(' + (ruleNum + 1) + ')">' + siteIcon('chev-r') + '</button>';
		}
		html += '</td></tr>';
		
		for (i = 0; i < ops.length; ++i)
		{
			html += '<tr><td align="center" valign="center"><input name="rb" type="checkbox" id="option' + i + '" onclick="setRule(' + ruleNum + ', ' + i + ')"';
			if (isRuleAllowed(ruleNum, i))
			{
				html += ' checked';
			}
			html += '><td colspan="2"><p><label for="option' + i + '">' + ops[i] + '</label></p></td></tr><tr><td></td><td style="padding-left:8pt;">' + op[1] + '. ' + op[2][i];
		}
		$('#form-rules').html(html);
	}
	
	showRule(0);
	</script>
<?php
}

?>