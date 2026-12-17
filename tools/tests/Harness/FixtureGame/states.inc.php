<?php

$machinestates = [
    2 => [
        'name' => 'start',
        'type' => 'game',
        'action' => 'stStart',
        'args' => 'argNoNotify',
    ],
    10 => [
        'name' => 'ask',
        'type' => 'multipleactiveplayer',
        'action' => 'stAsk',
        'args' => 'argAsk',
        'possibleactions' => ['actDone', 'actAnytime', 'actEveryoneOff', 'actFail', 'actStatic', 'actEliminate',
            'actTyped', 'actRoll', 'actShuffle', 'actHandOver', 'actStat', 'actSave'],
        'transitions' => ['' => 20],
    ],
    15 => [
        'name' => 'handOver',
        'type' => 'game',
        'action' => 'stHandOver',
        'args' => 'argNoNotify',
    ],
    20 => [
        'name' => 'finish',
        'type' => 'game',
        'action' => 'stFinish',
    ],
    25 => [
        'name' => 'everyone',
        'type' => 'multipleactiveplayer',
        'action' => 'stMakeEveryoneActive',
    ],
    30 => [
        'name' => 'turn',
        'type' => 'activeplayer',
        'args' => 'argTurn',
        'possibleactions' => ['actEnd', 'actAnytime', 'actReload', 'actToClass', 'actSave', 'actSaveAndLeave',
            'actSaveAndFail', 'actLeave', 'actRestore'],
    ],
    35 => [
        'name' => 'later',
        'type' => 'activeplayer',
        'possibleactions' => ['actRestore', 'actHandBack'],
    ],
];
