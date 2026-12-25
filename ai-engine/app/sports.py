from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any, Literal


TargetType = Literal["classification", "binary", "regression"]

DEFAULT_MIN_SAMPLES = 20


@dataclass(frozen=True)
class OutcomeSpec:
    code: str
    label: str


@dataclass(frozen=True)
class MarketSpec:
    code: str
    name: str
    category: str
    target_type: TargetType
    outcomes: tuple[OutcomeSpec, ...] = ()
    trainable: bool = True
    requires: tuple[str, ...] = ()
    derived_from: str | None = None
    line: float | None = None
    minimum_samples: int = DEFAULT_MIN_SAMPLES
    description: str = ""
    compatible_families: tuple[str, ...] = (
        "gradient_boosting",
        "linear",
        "tree",
        "neural",
        "sequence",
    )
    metadata: dict[str, Any] = field(default_factory=dict)


@dataclass(frozen=True)
class SportSpec:
    code: str
    label: str
    draw_allowed: bool
    statistical_models: tuple[str, ...]
    markets: tuple[MarketSpec, ...]


HOME_WIN = OutcomeSpec("home", "Home Win")
DRAW = OutcomeSpec("draw", "Draw")
AWAY_WIN = OutcomeSpec("away", "Away Win")

MATCH_RESULT_OUTCOMES_3 = (HOME_WIN, DRAW, AWAY_WIN)
MATCH_RESULT_OUTCOMES_2 = (HOME_WIN, AWAY_WIN)


def _football_markets() -> tuple[MarketSpec, ...]:
    markets: list[MarketSpec] = [
        MarketSpec(
            "match_result",
            "Match Result",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_3,
            description="Full-time 1X2 outcome.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "double_chance",
            "Double Chance",
            "result",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Two-outcome coverage derived from the calibrated 1X2 distribution.",
        ),
        MarketSpec(
            "double_chance_1up",
            "Double Chance - 1UP",
            "result",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Double chance with early payout once the backed side leads by one goal.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "home_win_either_half",
            "Home Team to Win Either Half",
            "halftime",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Home team wins either the first or the second half.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "away_win_either_half",
            "Away Team to Win Either Half",
            "halftime",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Away team wins either the first or the second half.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "both_halves_under_1_5",
            "Both Halves Under 1.5",
            "halftime",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Each half contains no more than one goal.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "draw_or_btts",
            "Draw or GG",
            "goals",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Match ends in a draw or both teams score.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "home_win_to_nil",
            "Home Team to Win to Nil",
            "defence",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Home team wins without conceding.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "away_win_to_nil",
            "Away Team to Win to Nil",
            "defence",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Away team wins without conceding.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        *[
            MarketSpec(
                code,
                name,
                category,
                "classification",
                (
                    OutcomeSpec("0", "0"),
                    OutcomeSpec("1", "1"),
                    OutcomeSpec("2", "2"),
                    OutcomeSpec("3plus", "3+"),
                ),
                trainable=False,
                derived_from="match_result",
                description=description,
                metadata={"statistical_model": "dixon_coles_poisson"},
            )
            for code, name, category, description in (
                ("excluded_goals_home", "Excluded Number of Goals - Home", "goals", "Home team goals excluding the selected number."),
                ("excluded_goals_away", "Excluded Number of Goals - Away", "goals", "Away team goals excluding the selected number."),
                ("excluded_goals_first_half", "Excluded Number of Goals - First Half", "halftime", "First-half goals excluding the selected number."),
            )
        ],
        MarketSpec(
            "ht_double_chance",
            "1st Half - Double Chance",
            "halftime",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="First-half double chance derived from the half-time score distribution.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "second_half_double_chance",
            "2nd Half - Double Chance",
            "halftime",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Second-half double chance derived from the second-half score distribution.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        *[
            MarketSpec(
                code,
                name,
                "goals",
                "classification",
                (
                    OutcomeSpec("1_3", "1-3"),
                    OutcomeSpec("2_4", "2-4"),
                    OutcomeSpec("2_5", "2-5"),
                ),
                trainable=False,
                derived_from="match_result",
                description=description,
                metadata={"statistical_model": "dixon_coles_poisson"},
            )
            for code, name, description in (
                ("multigoals", "Multigoals", "Total match goals falling inside a range."),
                ("second_half_multigoals", "2nd Half - Multigoals", "Second-half total goals falling inside a range."),
                ("home_multigoals", "Home Multigoals", "Home team goals falling inside a range."),
                ("away_multigoals", "Away Multigoals", "Away team goals falling inside a range."),
            )
        ],
        MarketSpec(
            "home_lead_by_one",
            "Home Team To Lead By 1 Goal At Any Time",
            "goals",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Whether the home team is ahead at any point in the match.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "away_lead_by_one",
            "Away Team To Lead By 1 Goal At Any Time",
            "goals",
            "classification",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            derived_from="match_result",
            description="Whether the away team is ahead at any point in the match.",
            metadata={"statistical_model": "dixon_coles_poisson"},
        ),
        MarketSpec(
            "draw_no_bet",
            "Draw No Bet",
            "result",
            "classification",
            (HOME_WIN, AWAY_WIN),
            trainable=False,
            derived_from="match_result",
            description="Draw-stake-refund market derived from calibrated 1X2 probabilities.",
        ),
    ]

    for line in (0.5, 1.5, 2.5, 3.5, 4.5, 5.5):
        slug = str(line).replace(".", "_")
        markets.append(
            MarketSpec(
                f"over_under_{slug}",
                f"Total Goals {line}",
                "goals",
                "binary",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                line=line,
                derived_from="match_result",
                description=f"Whether total match goals are over or under {line}.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            )
        )

    for side, label in (("home", "Home"), ("draw", "Draw"), ("away", "Away")):
        markets.append(
            MarketSpec(
                f"{side}_or_over_2_5",
                f"{label} or Over 2.5",
                "goals",
                "binary",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                trainable=False,
                derived_from="match_result",
                description=f"{label} win or at least three total match goals.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            )
        )

    for direction, label in (("under", "Under"), ("over", "Over")):
        markets.append(
            MarketSpec(
                f"double_chance_{direction}_4_5",
                f"Double Chance & {label} 4.5",
                "result",
                "classification",
                (
                    OutcomeSpec("home_or_draw", "Home or Draw"),
                    OutcomeSpec("home_or_away", "Home or Away"),
                    OutcomeSpec("draw_or_away", "Draw or Away"),
                ),
                trainable=False,
                derived_from="match_result",
                description=f"Double chance outcome combined with {label.lower()} 4.5 total goals.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            )
        )

    markets.extend(
        [
            MarketSpec(
                "point_spread",
                "Asian Handicap",
                "handicap",
                "classification",
                (HOME_WIN, AWAY_WIN),
                trainable=False,
                derived_from="match_result",
                description="Asian handicap cover probability derived from the match score distribution.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "second_half_result",
                "2nd Half Result",
                "halftime",
                "classification",
                MATCH_RESULT_OUTCOMES_3,
                trainable=False,
                derived_from="match_result",
                description="Second-half 1X2 outcome derived from the second-half goal expectancy.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "highest_scoring_half",
                "Highest Scoring Half",
                "halftime",
                "classification",
                (
                    OutcomeSpec("first_half", "1st Half"),
                    OutcomeSpec("second_half", "2nd Half"),
                    OutcomeSpec("tie", "Tie"),
                ),
                trainable=False,
                derived_from="match_result",
                description="Which half has more total goals, derived from first- and second-half goal distributions.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "home_team_goals",
                "Home Team Total Goals",
                "team_totals",
                "classification",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                trainable=False,
                derived_from="match_result",
                description="Home team total goals over/under line from the score distribution.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "home_clean_sheet",
                "Home Team Clean Sheet",
                "defence",
                "classification",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                trainable=False,
                derived_from="match_result",
                description="Whether the home team concedes no goals, derived from the score distribution.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "away_team_goals",
                "Away Team Total Goals",
                "team_totals",
                "classification",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                trainable=False,
                derived_from="match_result",
                description="Away team total goals over/under line from the score distribution.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "btts",
                "Both Teams To Score",
                "goals",
                "binary",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                derived_from="match_result",
                description="Both teams score at least one goal.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "ht_result",
                "Half-time Result",
                "halftime",
                "classification",
                MATCH_RESULT_OUTCOMES_3,
                requires=("ht_scores",),
                derived_from="match_result",
                description="Half-time 1X2 outcome.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "ht_over_under_0_5",
                "Half-time Goals 0.5",
                "halftime",
                "binary",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                line=0.5,
                derived_from="match_result",
                description="Whether first-half goals are over or under 0.5.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "ht_over_under_1_5",
                "Half-time Goals 1.5",
                "halftime",
                "binary",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                requires=("ht_scores",),
                line=1.5,
                derived_from="match_result",
                description="Whether first-half goals are over or under 1.5.",
            ),
            MarketSpec(
                "ht_over_under_2_5",
                "Half-time Goals 2.5",
                "halftime",
                "binary",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                line=2.5,
                derived_from="match_result",
                description="Whether first-half goals are over or under 2.5.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "ht_over_under_3_5",
                "Half-time Goals 3.5",
                "halftime",
                "binary",
                (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
                line=3.5,
                derived_from="match_result",
                description="Whether first-half goals are over or under 3.5.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "home_team_streak_3",
                "Home Team To Score 3 or More Goals in a Row",
                "goals",
                "classification",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                trainable=False,
                derived_from="match_result",
                description="Whether the home team scores three consecutive goals.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "away_team_streak_3",
                "Away Team To Score 3 or More Goals in a Row",
                "goals",
                "classification",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                trainable=False,
                derived_from="match_result",
                description="Whether the away team scores three consecutive goals.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "any_team_streak_3",
                "Any Team To Score 3 or More Goals in a Row",
                "goals",
                "classification",
                (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
                trainable=False,
                derived_from="match_result",
                description="Whether either team scores three consecutive goals.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "htft",
                "Half-time / Full-time",
                "halftime",
                "classification",
                (),
                trainable=False,
                requires=("ht_scores",),
                derived_from="match_result",
                description="Combined half-time and full-time result.",
            ),
            MarketSpec(
                "correct_score",
                "Correct Score",
                "score",
                "classification",
                (),
                trainable=False,
                derived_from="match_result",
                description="Exact scoreline distribution.",
                metadata={"statistical_model": "dixon_coles_poisson"},
            ),
            MarketSpec(
                "corners_over_under",
                "Total Corners",
                "corners",
                "regression",
                trainable=False,
                requires=("statistics", "corners"),
                description="Corner totals require reliable per-team corner samples.",
            ),
            MarketSpec(
                "cards_over_under",
                "Total Cards",
                "cards",
                "regression",
                trainable=False,
                requires=("statistics", "cards"),
                description="Card totals require reliable per-team card samples.",
            ),
        ]
    )
    return tuple(markets)


def _basketball_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Full-time winner (overtime included).",
            metadata={"statistical_model": "possession_efficiency"},
        ),
        MarketSpec(
            "point_spread",
            "Point Spread",
            "handicap",
            "regression",
            line=0.0,
            requires=("scoring_margin",),
            description="Home scoring margin model; spread cover probability is derived from the margin distribution.",
            metadata={"statistical_model": "possession_efficiency", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "total_points",
            "Total Points",
            "totals",
            "regression",
            line=220.5,
            requires=("total_score",),
            description="Combined points scored by both teams.",
            metadata={"statistical_model": "pace_adjusted_scoring", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "ht_total_points",
            "1st Half Total Points",
            "totals",
            "regression",
            line=90.5,
            requires=("ht_scores",),
            description="Combined first-half points; requires provider half-time scores.",
            metadata={"statistical_model": "first_half_pace_scoring", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "team_points",
            "Team Points",
            "team_totals",
            "regression",
            line=110.5,
            requires=("team_score",),
            description="Points scored by the home team.",
            metadata={"statistical_model": "team_efficiency", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "total_free_throws",
            "Total Free Throws",
            "totals",
            "regression",
            line=35.5,
            requires=("free_throw_stats",),
            description="Combined free throws made by both teams; requires historical box-score free-throw totals.",
            metadata={"statistical_model": "free_throw_rate", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "player_points",
            "Player Points",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level box scores.",
        ),
        MarketSpec(
            "player_rebounds",
            "Player Rebounds",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level box scores.",
        ),
        MarketSpec(
            "player_assists",
            "Player Assists",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level box scores.",
        ),
    )


def _tennis_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Match winner.",
            metadata={"statistical_model": "surface_adjusted_elo"},
        ),
        MarketSpec(
            "set_winner",
            "Set Winner",
            "set",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            requires=("set_scores",),
            description="Set winner; provider set scores required for full set-level modelling.",
            metadata={"statistical_model": "point_game_probability"},
        ),
        MarketSpec(
            "total_games",
            "Total Games",
            "totals",
            "regression",
            line=22.5,
            requires=("game_scores",),
            description="Total games in the match; requires provider game totals.",
            metadata={"statistical_model": "point_game_probability", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "total_sets",
            "Total Sets",
            "totals",
            "regression",
            line=2.5,
            requires=("set_scores",),
            description="Total sets played; requires provider set scores.",
            metadata={"statistical_model": "point_game_probability", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "correct_score",
            "Correct Score",
            "score",
            "classification",
            (),
            trainable=False,
            derived_from="match_result",
            description="Exact set-score distribution from the tennis scoring model.",
            metadata={"statistical_model": "point_game_probability"},
        ),
        MarketSpec(
            "game_handicap",
            "Game Handicap",
            "handicap",
            "regression",
            line=0.0,
            requires=("game_scores",),
            description="Game handicap margin; requires game-level totals.",
            metadata={"statistical_model": "point_game_probability", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "aces",
            "Aces",
            "player",
            "regression",
            trainable=False,
            requires=("match_statistics", "aces"),
            description="Requires point/match statistics from the provider.",
        ),
        MarketSpec(
            "double_faults",
            "Double Faults",
            "player",
            "regression",
            trainable=False,
            requires=("match_statistics", "double_faults"),
            description="Requires point/match statistics from the provider.",
        ),
    )


def _table_tennis_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Match winner over the best-of series.",
            metadata={"statistical_model": "rally_point_strength"},
        ),
        MarketSpec(
            "total_points",
            "Total Points",
            "totals",
            "regression",
            line=74.5,
            requires=("match_points",),
            description="Combined points scored in all sets of a table-tennis match.",
            metadata={"statistical_model": "rally_point_projection", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "first_game_total_points",
            "1st Game Total Points",
            "totals",
            "regression",
            line=19.5,
            requires=("game_scores",),
            description="Combined points scored in the first game/set of a table-tennis match.",
            metadata={"statistical_model": "first_game_pace_projection", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "point_spread",
            "Point Handicap",
            "handicap",
            "regression",
            line=0.0,
            requires=("match_points",),
            description="Point handicap over all sets; derived from the projected point margin.",
            metadata={"statistical_model": "rally_point_projection", "serve_outcomes": ("home", "away")},
        ),
    )


def _boxing_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Fight Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Fight winner; probability is anchored to the live market prior until a historical combat model is trained.",
            metadata={"statistical_model": "combat_market_prior"},
        ),
        MarketSpec(
            "total_rounds",
            "Total Rounds",
            "totals",
            "binary",
            (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
            line=6.5,
            trainable=False,
            description="Over/under the scheduled fight round total, from the de-vigged market prior.",
            metadata={"statistical_model": "combat_market_prior"},
        ),
        MarketSpec(
            "fight_goes_distance",
            "Will the Fight Go the Distance",
            "fight",
            "binary",
            (OutcomeSpec("yes", "Yes"), OutcomeSpec("no", "No")),
            trainable=False,
            description="Whether the fight reaches the final bell, from the de-vigged market prior.",
            metadata={"statistical_model": "combat_market_prior"},
        ),
    )


def _darts_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Darts match winner; probability uses the de-vigged market prior when available.",
            metadata={"statistical_model": "darts_market_prior"},
        ),
        MarketSpec(
            "first_leg_checkout_total",
            "1st Leg Checkout Total",
            "legs",
            "binary",
            (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
            line=40.5,
            trainable=False,
            description="Winning checkout score in the first leg, over or under 40.5.",
            metadata={"statistical_model": "darts_checkout_market_prior"},
        ),
    )


def _rugby_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_3,
            description="Full-time result including draw.",
            metadata={"statistical_model": "team_strength_scoring_distribution"},
        ),
        MarketSpec(
            "double_chance",
            "Double Chance",
            "result",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Two of the three full-time outcomes are covered.",
            metadata={"statistical_model": "team_strength_scoring_distribution"},
        ),
        MarketSpec(
            "draw_no_bet",
            "Draw No Bet",
            "result",
            "classification",
            (OutcomeSpec("home_dnb", "Home (Draw No Bet)"), OutcomeSpec("away_dnb", "Away (Draw No Bet)")),
            trainable=False,
            derived_from="match_result",
            description="Stake returned if the match ends level.",
            metadata={"statistical_model": "team_strength_scoring_distribution"},
        ),
        MarketSpec(
            "handicap",
            "Handicap",
            "handicap",
            "regression",
            line=0.0,
            requires=("scoring_margin",),
            description="Home scoring margin model used to derive handicap cover probabilities.",
            metadata={"statistical_model": "team_strength_scoring_distribution", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "total_points",
            "Total Points",
            "totals",
            "regression",
            line=45.5,
            requires=("total_score",),
            description="Combined match points.",
            metadata={"statistical_model": "scoring_distribution", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "team_points",
            "Team Points",
            "team_totals",
            "regression",
            line=22.5,
            requires=("team_score",),
            description="Home team points.",
            metadata={"statistical_model": "team_strength", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "winning_margin",
            "Winning Margin",
            "handicap",
            "regression",
            line=0.0,
            requires=("scoring_margin",),
            description="Signed home winning margin.",
            metadata={"statistical_model": "scoring_distribution", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "total_tries",
            "Total Tries",
            "totals",
            "regression",
            line=5.5,
            requires=("match_statistics", "tries"),
            description="Requires provider try counts.",
            metadata={"statistical_model": "scoring_distribution"},
        ),
    )


def _ice_hockey_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            description="Regulation winner; shootout/OT resolved per provider settlement rules.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted"},
        ),
        MarketSpec(
            "double_chance",
            "Double Chance",
            "result",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Two of the three regulation-time outcomes are covered.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted"},
        ),
        MarketSpec(
            "home_team_goals",
            "Home Team Total Goals",
            "team_totals",
            "classification",
            (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
            trainable=False,
            derived_from="match_result",
            description="Home team goals over/under line from the hockey scoring distribution.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted"},
        ),
        MarketSpec(
            "away_team_goals",
            "Away Team Total Goals",
            "team_totals",
            "classification",
            (OutcomeSpec("over", "Over"), OutcomeSpec("under", "Under")),
            trainable=False,
            derived_from="match_result",
            description="Away team goals over/under line from the hockey scoring distribution.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted"},
        ),
        MarketSpec(
            "puck_line",
            "Puck Line",
            "handicap",
            "regression",
            line=-1.5,
            requires=("scoring_margin",),
            description="Goal margin model for puck-line cover probabilities.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "total_goals",
            "Total Goals",
            "totals",
            "regression",
            line=5.5,
            requires=("total_score",),
            description="Combined goals.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "team_goals",
            "Team Goals",
            "team_totals",
            "regression",
            line=2.5,
            requires=("team_score",),
            description="Home team goals.",
            metadata={"statistical_model": "goal_distribution_goalie_adjusted", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "period_results",
            "Period Results",
            "period",
            "classification",
            trainable=False,
            requires=("period_scores",),
            description="Requires period-by-period scores.",
        ),
        MarketSpec(
            "player_shots",
            "Player Shots",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level shot totals.",
        ),
    )


def _cricket_markets() -> tuple[MarketSpec, ...]:
    return (
        MarketSpec(
            "match_result",
            "Match Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_3,
            description="Match winner including no-result/draw handling from provider data.",
            metadata={"statistical_model": "innings_run_rate"},
        ),
        MarketSpec(
            "double_chance",
            "Double Chance",
            "result",
            "classification",
            (
                OutcomeSpec("home_or_draw", "Home or Draw"),
                OutcomeSpec("home_or_away", "Home or Away"),
                OutcomeSpec("draw_or_away", "Draw or Away"),
            ),
            trainable=False,
            derived_from="match_result",
            description="Two of the three full-time outcomes are covered.",
            metadata={"statistical_model": "innings_run_rate"},
        ),
        MarketSpec(
            "draw_no_bet",
            "Draw No Bet",
            "result",
            "classification",
            (OutcomeSpec("home_dnb", "Home (Draw No Bet)"), OutcomeSpec("away_dnb", "Away (Draw No Bet)")),
            trainable=False,
            derived_from="match_result",
            description="Stake returned if the match ends level or has no result.",
            metadata={"statistical_model": "innings_run_rate"},
        ),
        MarketSpec(
            "handicap",
            "Handicap",
            "handicap",
            "regression",
            line=0.0,
            requires=("scoring_margin",),
            description="Run-margin handicap derived from the innings scoring distribution.",
            metadata={"statistical_model": "innings_run_rate", "serve_outcomes": ("home", "away")},
        ),
        MarketSpec(
            "innings_winner",
            "Innings Winner",
            "result",
            "classification",
            MATCH_RESULT_OUTCOMES_2,
            requires=("innings_scores",),
            description="First-innings leader; requires innings-level scores.",
            metadata={"statistical_model": "innings_run_rate"},
        ),
        MarketSpec(
            "total_runs",
            "Total Runs",
            "totals",
            "regression",
            line=300.5,
            requires=("total_score",),
            description="Combined runs in the match.",
            metadata={"statistical_model": "innings_run_rate", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "team_runs",
            "Team Runs",
            "team_totals",
            "regression",
            line=150.5,
            requires=("team_score",),
            description="Home team runs.",
            metadata={"statistical_model": "innings_run_rate", "serve_outcomes": ("over", "under")},
        ),
        MarketSpec(
            "total_wickets",
            "Total Wickets",
            "totals",
            "regression",
            trainable=False,
            requires=("innings_scores", "wickets"),
            description="Requires innings-level wicket counts.",
        ),
        MarketSpec(
            "player_runs",
            "Player Runs",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level batting statistics.",
        ),
        MarketSpec(
            "player_wickets",
            "Player Wickets",
            "player",
            "regression",
            trainable=False,
            requires=("player_statistics",),
            description="Requires player-level bowling statistics.",
        ),
        MarketSpec(
            "over_predictions",
            "Over-Based Predictions",
            "over",
            "regression",
            trainable=False,
            requires=("ball_by_ball", "over_scores"),
            description="Requires ball-by-ball or over-level data.",
        ),
    )


SPORTS: dict[str, SportSpec] = {
    "football": SportSpec(
        "football",
        "Football",
        True,
        ("dixon_coles", "poisson", "bivariate_poisson"),
        _football_markets(),
    ),
    "basketball": SportSpec(
        "basketball",
        "Basketball",
        False,
        ("possession_efficiency", "team_efficiency", "pace_adjusted_scoring"),
        _basketball_markets(),
    ),
    "tennis": SportSpec(
        "tennis",
        "Tennis",
        False,
        ("surface_adjusted_strength", "point_game_probability"),
        _tennis_markets(),
    ),
    "table_tennis": SportSpec(
        "table_tennis",
        "Table Tennis",
        False,
        ("rally_point_strength", "rally_point_projection", "first_to_three_scoring"),
        _table_tennis_markets(),
    ),
    "boxing": SportSpec(
        "boxing",
        "Boxing",
        False,
        ("combat_market_prior",),
        _boxing_markets(),
    ),
    "darts": SportSpec(
        "darts",
        "Darts",
        False,
        ("darts_market_prior", "darts_checkout_market_prior"),
        _darts_markets(),
    ),
    "rugby": SportSpec(
        "rugby",
        "Rugby",
        True,
        ("scoring_distribution", "team_strength"),
        _rugby_markets(),
    ),
    "ice_hockey": SportSpec(
        "ice_hockey",
        "Ice Hockey",
        False,
        ("goal_distribution_goalie_adjusted", "goalie_adjustment"),
        _ice_hockey_markets(),
    ),
    "cricket": SportSpec(
        "cricket",
        "Cricket",
        True,
        ("innings_run_rate", "wicket_projection", "format_adjusted_scoring"),
        _cricket_markets(),
    ),
}

MARKET_ALIASES: dict[str, str] = {
    "match_winner": "match_result",
    "match winner": "match_result",
    "winner": "match_result",
    "1x2": "match_result",
    "moneyline": "match_result",
    "total": "total_points",
    "totals": "total_points",
    "over_under": "over_under_2_5",
    "btts": "btts",
    "both_teams_to_score": "btts",
    "half_time_result": "ht_result",
    "half-time result": "ht_result",
    "correct score": "correct_score",
    "puckline": "puck_line",
    "run_line": "handicap",
    "points_spread": "point_spread",
    "spread": "point_spread",
    "set winner": "set_winner",
    "game handicap": "game_handicap",
    "winning margin": "winning_margin",
    "total tries": "total_tries",
    "total goals": "total_goals",
    "team goals": "team_goals",
    "total runs": "total_runs",
    "team runs": "team_runs",
    "total wickets": "total_wickets",
    "player points": "player_points",
    "player rebounds": "player_rebounds",
    "player assists": "player_assists",
    "player runs": "player_runs",
    "player wickets": "player_wickets",
    "player shots": "player_shots",
    "total games": "total_games",
    "total sets": "total_sets",
    "aces": "aces",
    "double faults": "double_faults",
    "point handicap": "point_spread",
    "table tennis total points": "total_points",
    "table tennis winner": "match_result",
    "total points": "total_points",
    "team points": "team_points",
    "ht total points": "ht_total_points",
    "1st half total points": "ht_total_points",
    "first half total points": "ht_total_points",
    "1st half over/under": "ht_total_points",
    "first half over/under": "ht_total_points",
    "1st half total": "ht_total_points",
    "first half total": "ht_total_points",
    "first game total points": "first_game_total_points",
    "1st game total points": "first_game_total_points",
    "1st game - total points": "first_game_total_points",
    "1st set total points": "first_game_total_points",
    "first set total points": "first_game_total_points",
    "total free throws": "total_free_throws",
    "total free throws scored": "total_free_throws",
    "free throws": "total_free_throws",
    "inning winner": "innings_winner",
}


def normalize_sport(sport: str | None) -> str:
    normalized = (sport or "football").strip().lower().replace("-", "_").replace(" ", "_")
    if normalized == "hockey":
        return "ice_hockey"
    return normalized


def normalize_market(market: str | None, sport: str = "football") -> str:
    raw = (market or "match_result").strip().lower()
    slug = raw.replace("-", "_").replace(" ", "_")
    if raw in MARKET_ALIASES:
        return MARKET_ALIASES[raw]
    if slug in MARKET_ALIASES:
        return MARKET_ALIASES[slug]
    # Sport-specific "match winner" already mapped to match_result. Handle
    # over/under aliases such as "over_under_2.5".
    if slug.startswith("over_under_"):
        return slug.replace(".", "_")
    return slug


def get_sport(sport: str) -> SportSpec:
    normalized = normalize_sport(sport)
    if normalized not in SPORTS:
        raise ValueError(f"Unsupported sport '{sport}'. Available sports: {', '.join(sorted(SPORTS))}.")
    return SPORTS[normalized]


def get_market(sport: str, market: str) -> MarketSpec:
    spec = get_sport(sport)
    normalized = normalize_market(market, spec.code)
    for entry in spec.markets:
        if entry.code == normalized:
            return entry
    raise ValueError(
        f"Market '{market}' is not configured for {spec.label}. "
        f"Available markets: {', '.join(entry.code for entry in spec.markets)}."
    )


def list_markets(sport: str) -> list[dict[str, Any]]:
    spec = get_sport(sport)
    return [market_summary(entry) for entry in spec.markets]


def market_summary(market: MarketSpec) -> dict[str, Any]:
    return {
        "code": market.code,
        "name": market.name,
        "category": market.category,
        "target_type": market.target_type,
        "outcomes": [{"code": outcome.code, "label": outcome.label} for outcome in market.outcomes],
        "trainable": market.trainable,
        "requires": list(market.requires),
        "derived_from": market.derived_from,
        "line": market.line,
        "minimum_samples": market.minimum_samples,
        "description": market.description,
        "compatible_families": list(market.compatible_families),
        "metadata": dict(market.metadata),
    }


def sports_overview() -> dict[str, Any]:
    return {
        "sports": {
            code: {
                "code": spec.code,
                "label": spec.label,
                "draw_allowed": spec.draw_allowed,
                "statistical_models": list(spec.statistical_models),
                "markets": [market_summary(market) for market in spec.markets],
            }
            for code, spec in SPORTS.items()
        }
    }


def _match_stat(match: Any, key: str) -> float | None:
    """Read an optional provider statistic without assuming it exists."""
    stats = getattr(match, "stats", None)
    if isinstance(stats, dict):
        value = stats.get(key)
        if value is not None:
            try:
                return float(value)
            except (TypeError, ValueError):
                return None
    return None


def _outcome_index_from_score(home: int, away: int, draw_allowed: bool) -> int:
    if home > away:
        return 0
    if home == away:
        return 1 if draw_allowed else 0
    return 2 if draw_allowed else 1


def extract_target(match: Any, sport: str, market: str) -> float | int | None:
    """Extract the supervised target for a sport/market from a training row.

    Returns ``None`` when the row lacks the information required by the market.
    The caller must skip missing targets rather than imputing them.
    """
    spec = get_sport(sport)
    market_spec = get_market(spec.code, market)
    home = int(getattr(match, "home_goals", 0))
    away = int(getattr(match, "away_goals", 0))
    total = home + away
    margin = home - away
    code = market_spec.code

    if code == "match_result" or code == "set_winner" or code == "innings_winner":
        return _outcome_index_from_score(home, away, spec.draw_allowed)

    if code == "btts":
        return 0 if home > 0 and away > 0 else 1  # outcomes: yes, no

    if code.startswith("over_under_"):
        line = market_spec.line if market_spec.line is not None else 2.5
        return 0 if total > line else 1  # outcomes: over, under

    if code == "ht_result":
        ht_home = getattr(match, "ht_home_goals", None)
        ht_away = getattr(match, "ht_away_goals", None)
        if ht_home is None or ht_away is None:
            return None
        return _outcome_index_from_score(int(ht_home), int(ht_away), True)

    if code == "ht_over_under_1_5":
        ht_home = getattr(match, "ht_home_goals", None)
        ht_away = getattr(match, "ht_away_goals", None)
        if ht_home is None or ht_away is None:
            return None
        return 0 if int(ht_home) + int(ht_away) > 1.5 else 1

    if code == "ht_total_points":
        ht_home = getattr(match, "ht_home_goals", None)
        ht_away = getattr(match, "ht_away_goals", None)
        if ht_home is None or ht_away is None:
            return None
        return float(int(ht_home) + int(ht_away))

    if code in {"double_chance", "draw_no_bet", "htft", "correct_score"}:
        return None  # derived from the match-result distribution

    if code in {"point_spread", "handicap", "winning_margin", "puck_line", "game_handicap"}:
        if sport == "table_tennis" and code == "point_spread":
            return _match_stat(match, "point_margin")
        return float(margin)

    if code == "total_points" and sport == "table_tennis":
        return _match_stat(match, code)

    if code == "first_game_total_points":
        return _match_stat(match, code)

    if code in {"total_points", "total_goals", "total_runs", "total_games", "total_tries", "total_wickets"}:
        override = _match_stat(match, code)
        if override is not None:
            return override
        if code in {"total_points", "total_goals", "total_runs"}:
            return float(total)
        return _match_stat(match, "total_score")

    if code in {"team_points", "team_goals", "team_runs"}:
        override = _match_stat(match, code)
        if override is not None:
            return override
        return float(home)

    if code == "total_free_throws":
        return _match_stat(match, code)

    if code in {"total_sets", "aces", "double_faults", "period_results", "player_shots", "player_runs", "player_wickets", "player_points", "player_rebounds", "player_assists", "over_predictions"}:
        return _match_stat(match, code)

    return None


def outcomes_for(sport: str, market: str) -> tuple[OutcomeSpec, ...]:
    spec = get_market(sport, market)
    if spec.outcomes:
        return spec.outcomes
    return ()
