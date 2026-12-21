<?php
/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * 51 State implementation : © Pavel Kulagin (KuWizard) kuzwiz@mail.ru
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * states.inc.php
 *
 * 51 State game states description
 *
 */

require_once __DIR__ . '/modules/php/constants.inc.php';

$machinestates = [
    // The initial state. Please do not modify.
    ST_GAME_SETUP => [
        'name' => 'gameSetup',
        'description' => '',
        'type' => 'manager',
        'action' => 'stGameSetup',
        'transitions' => ['' => ST_CHOOSE_FACTION],
    ],

    ST_RESOLVE_STACK => [
        'name' => 'resolveStack',
        'type' => 'game',
        'args' => 'argNoNotify',
        'transitions' => [],
    ],

    ST_NEXT_ROUND => [
        'name' => 'nextRound',
        'args' => 'argNoNotify',
        'description' => '',
        'action' => 'stNextRound',
        'type' => 'game',
    ],

    ST_PHASE_ONE_LOOKOUT_SETUP => [
        'name' => 'phaseOneLookoutSetup',
        'description' => '',
        'args' => 'argNoNotify',
        'action' => 'stPhaseOneLookoutSetup',
        'type' => 'game',
    ],

    ST_PHASE_ONE_LOOKOUT_DRAW => [
        'name' => 'phaseOneLookoutDraw',
        'description' => '',
        'args' => 'argNoNotify',
        'action' => 'stPhaseOneLookoutDraw',
        'type' => 'game',
    ],

    ST_PHASE_ONE_LOOKOUT_DISCARD => [
        'name' => 'phaseOneLookoutDiscard',
        'description' => '',
        'args' => 'argNoNotify',
        'action' => 'stPhaseOneLookoutDiscard',
        'type' => 'game',
    ],

    ST_PHASE_TWO_PRODUCTION => [
        'name' => 'phaseTwoProduction',
        'description' => '',
        'action' => 'stPhaseTwoProduction',
        'type' => 'game',
    ],

    ST_CREATE_RESOURCE_SOURCE_MAP => [
        'name' => 'createResourceSourceMap',
        'description' => '',
        'args' => 'argNoNotify',
        'action' => 'stCreateResourceSourceMap',
        'type' => 'game',
    ],

    ST_PROCESS_SOURCE_MAP => [
        'name' => 'processSourceMap',
        'description' => '',
        'args' => 'argNoNotify',
        'action' => 'stProcessSourceMap',
        'type' => 'game',
    ],

    ST_PHASE_FOUR_CLEANUP => [
        'name' => 'phaseFourCleanup',
        'args' => 'argNoNotify',
        'description' => '',
        'action' => 'stPhaseFourCleanup',
        'type' => 'game',
    ],
];

