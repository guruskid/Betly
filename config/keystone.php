<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Keystone board
    |--------------------------------------------------------------------------
    |
    | Keystone surfaces the goal markets the model trusts most. A single pick
    | lands around 94% on settled history; each extra leg multiplies that down,
    | so the board publishes the combined figure instead of claiming certainty.
    |
    | `min_probability` is the model floor a candidate must hit, and
    | `min_score` is the floor after the 0-0 risk screen has been applied.
    |
    */

    'min_probability' => (int) env('KEYSTONE_MIN_PROBABILITY', 85),

    'min_score' => (int) env('KEYSTONE_MIN_SCORE', 88),

    /** How many of the three bookmakers must price a leg before it is
     *  published. 2 means a single feed outage cannot empty the board while
     *  still ruling out calls only one bookmaker offers. */
    'min_bookmakers' => (int) env('KEYSTONE_MIN_BOOKMAKERS', 2),

    /** How many legs the board may draw from. */
    'pool' => 12,

];
