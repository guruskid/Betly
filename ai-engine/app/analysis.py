"""AI review layer that sits on top of the mathematical prediction models.

The language model never produces probabilities. It receives a verified
evidence pack built from the fixture features, the Dixon-Coles goal model and
the XGBoost components, and returns prose that is validated before storage.
"""

from __future__ import annotations

import hashlib
import json
import logging
import re
from datetime import UTC, datetime
from typing import Any

from app.model_store import prediction_components
from app.ollama import (
    OllamaClient,
    OllamaEmptyAnalysis,
    OllamaError,
    OllamaInvalidResponse,
    OllamaInventedStat,
    get_ollama_settings,
)
from app.schemas import (
    AnalysisDataQuality,
    AnalysisEvidence,
    AnalysisMarketNote,
    AnalysisMeta,
    AnalysisOutcomeVector,
    AnalysisPrediction,
    AnalysisRequest,
    AnalysisResponse,
    AnalysisTeamText,
    FixtureFeatures,
    MatchAnalysis,
    TeamFeatures,
)


logger = logging.getLogger("betly.ai.analysis")

# Canonical settlement meaning of every market Betly publishes. These strings
# are shown to the model and must stay aligned with the Laravel settlement
# service; a mismatch would let the analyst describe the wrong bet.
MARKET_TERMINOLOGY: dict[str, str] = {
    "1X2": "Match Result (1X2): 1 = home team wins, X = draw, 2 = away team wins at full-time.",
    "BTTS": "Both Teams To Score: Yes = both teams score at least one goal; No = at least one team fails to score.",
    "OVER_UNDER_2_5": "Total Goals 2.5: Over 2.5 = at least three total goals; Under 2.5 = two goals or fewer.",
    "DOUBLE_CHANCE": "Double Chance: 1X = home win or draw; 12 = either team wins (no draw); X2 = draw or away win.",
    "CORRECT_SCORE": "Correct Score: the exact final scoreline after 90 minutes plus stoppage time.",
    "HALF_TIME_RESULT": "Half-Time Result: 1 = home team leads at half-time; X = level at half-time; 2 = away team leads at half-time.",
}

MARKET_CODE_TERMS: dict[str, str] = {
    "match_result": "1X2",
    "double_chance": "DOUBLE_CHANCE",
    "draw_no_bet": "1X2",
    "over_under_0_5": "OVER_UNDER_2_5",
    "over_under_1_5": "OVER_UNDER_2_5",
    "over_under_2_5": "OVER_UNDER_2_5",
    "over_under_3_5": "OVER_UNDER_2_5",
    "btts": "BTTS",
    "correct_score": "CORRECT_SCORE",
    "ht_result": "HALF_TIME_RESULT",
    "ht_over_under_1_5": "HALF_TIME_RESULT",
    "htft": "HALF_TIME_RESULT",
    "corners_over_under": "CORNERS",
    "cards_over_under": "CARDS",
}

# Quality thresholds are shared with the deterministic fallback so the risk gate
# behaves the same whether or not the LLM answered.
GOOD_QUALITY = 0.7
LIMITED_QUALITY = 0.4

DISAGREEMENT_THRESHOLD = 0.08
SERVED_DISAGREEMENT_THRESHOLD = 0.12

MAX_SUMMARY = 1200
MAX_TEAM_TEXT = 900
MAX_EXPLANATION = 1600
MAX_LIST_ITEMS = 8
MAX_LIST_ITEM = 260

SYSTEM_PROMPT = """You are Betly's sport intelligence analyst. You review a match using ONLY the verified data supplied in the user message.

Absolute rules:
- Never invent statistics, injuries, line-ups, player availability, transfers, historical results or news.
- Never state a probability that is not present in the supplied model output.
- Never claim a prediction is guaranteed, certain, safe or a sure win.
- Never override the mathematical probabilities with your own opinion.
- If information is missing, say so explicitly instead of guessing.
- Treat the supplied data as the only evidence. Do not use prior knowledge about teams or competitions.
- Do not repeat or echo the input JSON; write a new analysis.
- Explain agreement and disagreement between the statistical model and XGBoost using the supplied comparison.
- Treat a low-probability top outcome (such as a correct score) or a near-even market (such as BTTS near 50%) as an estimate, not a likely result.
- Be concise: the response must fit a small CPU-only model budget.

Return ONLY compact JSON with exactly these keys (no extra keys):
{
  "summary": "max 25 words",
  "team_analysis": {"home": "max 15 words", "away": "max 15 words"},
  "market_analysis": [{"market_code": "supplied code", "assessment": "max 15 words"}],
  "model_agreement": "max 15 words",
  "model_disagreement": ["max 15 words"],
  "data_quality": {"status": "good|limited|poor", "missing_information": ["max 8 words"]},
  "risks": ["max 10 words"],
  "recommended_review": false,
  "explanation": "max 20 words"
}

Use at most two market_analysis entries, two disagreements and two risks. Do not include probabilities that were not supplied."""


def _component_vector(values: Any) -> AnalysisOutcomeVector | None:
    if values is None:
        return None

    return AnalysisOutcomeVector(
        home=round(float(values[0]) * 100, 1),
        draw=round(float(values[1]) * 100, 1),
        away=round(float(values[2]) * 100, 1),
    )


def _served_vector(prediction: AnalysisPrediction) -> AnalysisOutcomeVector | None:
    market = next((item for item in prediction.markets if item.code == "match_result"), None)
    if market is None:
        return None

    by_code = {outcome.code: outcome.probability for outcome in market.outcomes}

    return AnalysisOutcomeVector(
        home=round(float(by_code["home"]), 1) if "home" in by_code else None,
        draw=round(float(by_code["draw"]), 1) if "draw" in by_code else None,
        away=round(float(by_code["away"]), 1) if "away" in by_code else None,
    )


def missing_information(features: FixtureFeatures) -> list[str]:
    """Coverage gaps derived from the feature payload alone."""

    missing: list[str] = []
    home = features.home
    away = features.away

    if min(home.matches, away.matches) < 4:
        missing.append("Fewer than four recent matches for at least one team; goal rates are shrunk toward the league average.")
    if features.league.sample_size < 30:
        missing.append("The competition sample is small, so league scoring rates are less reliable.")
    if home.xg_for is None or away.xg_for is None:
        missing.append("Expected goals (xG) are unavailable for at least one team.")
    if not (home.lineup_available and away.lineup_available):
        missing.append("Confirmed line-ups are unavailable for at least one team.")
    if home.injuries is None or away.injuries is None:
        missing.append("Injury counts are unavailable for at least one team.")
    if features.h2h.matches < 3:
        missing.append("Fewer than three head-to-head meetings are available.")
    if not features.market.available:
        missing.append("Bookmaker odds are unavailable, so value edges cannot be assessed.")
    if features.fixture.data_source == "demo":
        missing.append("This fixture uses demonstration data and must not be treated as real evidence.")

    return missing


def quality_status(quality: float | None, missing_count: int) -> str:
    score = 0.5 if quality is None else float(quality)
    if score < LIMITED_QUALITY or missing_count >= 5:
        return "poor"
    if score < GOOD_QUALITY or missing_count >= 2:
        return "limited"

    return "good"


def disagreement_items(
    features: FixtureFeatures,
    statistical: Any,
    machine_learning: Any,
    served: AnalysisOutcomeVector | None,
    statistical_expected: tuple[float, float],
    ensemble_expected: tuple[float, float],
) -> list[str]:
    """Deterministic model-agreement checks; never delegated to the LLM."""

    items: list[str] = []
    home = features.fixture.home_team
    away = features.fixture.away_team

    if machine_learning is not None:
        labels = (f"{home} win", "draw", f"{away} win")
        for index, label in enumerate(labels):
            gap = abs(float(statistical[index]) - float(machine_learning[index]))
            if gap > DISAGREEMENT_THRESHOLD:
                items.append(
                    f"The models disagree on the {label}: Dixon-Coles {statistical[index] * 100:.1f}% "
                    f"versus XGBoost {machine_learning[index] * 100:.1f}%."
                )

        goal_gap = abs((statistical_expected[0] + statistical_expected[1]) - (ensemble_expected[0] + ensemble_expected[1]))
        if goal_gap > 0.5:
            items.append(
                "The statistical and ensemble goal expectancies differ by more than half a goal, "
                "so the total-goals markets are less stable."
            )

    if served is not None and served.home is not None and served.draw is not None and served.away is not None:
        for index, (label, offered) in enumerate(((f"{home} win", served.home), ("draw", served.draw), (f"{away} win", served.away))):
            gap = abs(float(statistical[index]) * 100 - offered)
            if gap > SERVED_DISAGREEMENT_THRESHOLD * 100:
                items.append(
                    f"The published probability for the {label} ({offered:.1f}%) differs from the current "
                    f"statistical estimate ({statistical[index] * 100:.1f}%); the stored prediction may be stale."
                )

    return items[:MAX_LIST_ITEMS]


def build_evidence(
    features: FixtureFeatures,
    prediction: AnalysisPrediction,
    statistical: Any,
    machine_learning: Any,
    ensemble: Any,
    statistical_expected: tuple[float, float],
    ensemble_expected: tuple[float, float],
) -> AnalysisEvidence:
    missing = missing_information(features)
    served = _served_vector(prediction)
    quality = prediction.data_quality
    status = quality_status(quality, len(missing))
    glossary = {key: MARKET_TERMINOLOGY[key] for key in ("1X2", "BTTS", "OVER_UNDER_2_5", "DOUBLE_CHANCE", "CORRECT_SCORE", "HALF_TIME_RESULT")}

    return AnalysisEvidence(
        statistical=_component_vector(statistical),
        machine_learning=_component_vector(machine_learning),
        ensemble=_component_vector(ensemble),
        expected_goals={
            "home": round(float(ensemble_expected[0]), 2),
            "away": round(float(ensemble_expected[1]), 2),
            "total": round(float(ensemble_expected[0] + ensemble_expected[1]), 2),
        },
        statistical_expected_goals={
            "home": round(float(statistical_expected[0]), 2),
            "away": round(float(statistical_expected[1]), 2),
            "total": round(float(statistical_expected[0] + statistical_expected[1]), 2),
        },
        disagreement=disagreement_items(
            features,
            statistical,
            machine_learning,
            served,
            statistical_expected,
            ensemble_expected,
        ),
        missing_information=missing,
        data_quality=status,
        market_glossary=glossary,
    )


def _team_snapshot(team: TeamFeatures) -> dict[str, Any]:
    matches = max(1, team.matches)

    return {
        "matches": team.matches,
        "wins": team.wins,
        "draws": team.draws,
        "losses": team.losses,
        "goals_for": team.goals_for,
        "goals_against": team.goals_against,
        "goals_for_per_match": round(team.goals_for / matches, 2),
        "goals_against_per_match": round(team.goals_against / matches, 2),
        "btts_count": team.btts,
        "over_2_5_count": team.over_2_5,
        "clean_sheets": team.clean_sheets,
        "failed_to_score": team.failed_to_score,
        "xg_for": team.xg_for,
        "xg_against": team.xg_against,
        "rest_days": team.rest_days,
        "injuries": team.injuries,
        "standing_position": team.standing_position,
        "points_per_game": team.points_per_game,
        "recent_goals_for": team.recent_goals_for,
        "recent_goals_against": team.recent_goals_against,
        "home_matches": team.home_matches,
        "home_wins": team.home_wins,
        "home_draws": team.home_draws,
        "home_losses": team.home_losses,
        "home_goals_for": team.home_goals_for,
        "home_goals_against": team.home_goals_against,
        "away_matches": team.away_matches,
        "away_wins": team.away_wins,
        "away_draws": team.away_draws,
        "away_losses": team.away_losses,
        "away_goals_for": team.away_goals_for,
        "away_goals_against": team.away_goals_against,
        "lineup_available": team.lineup_available,
    }


def _has_content(analysis: MatchAnalysis) -> bool:
    """True when the LLM produced anything usable.

    A small model occasionally echoes the input JSON or stops on an empty
    object. Those responses are valid JSON but carry no review, so the caller
    falls back to the deterministic analysis instead of storing a blank result.
    """

    return bool(
        analysis.summary.strip()
        or analysis.team_analysis.home.strip()
        or analysis.team_analysis.away.strip()
        or analysis.model_agreement.strip()
        or analysis.explanation.strip()
        or analysis.market_analysis
        or analysis.risks
    )


# Trimmed to the markets an analyst can meaningfully comment on. Sending the
# whole board (14 markets plus nine HT/FT outcomes) triples the prompt on a
# CPU-only VPS and pushes one call past the timeout.
PROMPT_MARKET_CODES = (
    "match_result",
    "btts",
    "over_under_2_5",
    "over_under_3_5",
    "double_chance",
    "correct_score",
)


def _format_team_line(name: str, team: TeamFeatures) -> str:
    snapshot = _team_snapshot(team)
    xg = "n/a"
    if team.xg_for is not None and team.xg_against is not None:
        xg = f"{team.xg_for:.2f} for / {team.xg_against:.2f} against"
    position = f", league position {team.standing_position}" if team.standing_position is not None else ""
    venue = (
        f", home {snapshot['home_wins']}W {snapshot['home_draws']}D {snapshot['home_losses']}L "
        f"({snapshot['home_goals_for']}:{snapshot['home_goals_against']} in {snapshot['home_matches']}), "
        f"away {snapshot['away_wins']}W {snapshot['away_draws']}D {snapshot['away_losses']}L "
        f"({snapshot['away_goals_for']}:{snapshot['away_goals_against']} in {snapshot['away_matches']})"
    )
    recent = ""
    if team.recent_goals_for is not None and team.recent_goals_against is not None:
        recent = f", recent weighted {team.recent_goals_for:.2f} GF / {team.recent_goals_against:.2f} GA"

    return (
        f"{name} ({snapshot['matches']} matches{position}): "
        f"{snapshot['wins']}W {snapshot['draws']}D {snapshot['losses']}L, "
        f"{snapshot['goals_for']} GF, {snapshot['goals_against']} GA, "
        f"{snapshot['goals_for_per_match']:.2f} GF/game, {snapshot['goals_against_per_match']:.2f} GA/game, "
        f"xG {xg}, {snapshot['clean_sheets']} clean sheets, "
        f"failed to score {snapshot['failed_to_score']}, BTTS {snapshot['btts_count']}/{snapshot['matches']}, "
        f"over 2.5 {snapshot['over_2_5_count']}/{snapshot['matches']}, "
        f"rest {snapshot['rest_days']} days, injuries {snapshot['injuries']}, "
        f"PPG {snapshot['points_per_game']:.2f}{venue}{recent}, "
        f"lineup {'available' if snapshot['lineup_available'] else 'unavailable'}"
    )


def _format_three(vector: AnalysisOutcomeVector | None) -> str:
    if vector is None or vector.home is None or vector.draw is None or vector.away is None:
        return "n/a"

    return f"{vector.home:.1f}/{vector.draw:.1f}/{vector.away:.1f}"


def _fmt(value: float | None, digits: int = 2) -> str:
    return "n/a" if value is None else f"{value:.{digits}f}"


def _prompt_safe(value: str | None, limit: int = 80) -> str:
    """Collapse provider-controlled text so a team name cannot break the prompt."""

    return " ".join((value or "").split())[:limit]


_PERCENT_RE = re.compile(r"(\d{1,3}(?:\.\d+)?)\s*%")


def _percentages(text: str) -> list[float]:
    return [round(float(match.group(1)), 2) for match in _PERCENT_RE.finditer(text)]


def analysis_texts(analysis: MatchAnalysis) -> list[str]:
    """All prose fields that a reviewer would read, for safety checks."""

    texts = [
        analysis.summary,
        analysis.team_analysis.home,
        analysis.team_analysis.away,
        analysis.model_agreement,
        *analysis.model_disagreement,
        *analysis.risks,
        analysis.explanation,
    ]
    for note in analysis.market_analysis:
        texts.extend([note.assessment, note.confidence_note])

    return [text for text in texts if text]


def unsupported_percentages(
    analysis: MatchAnalysis,
    prompt: str,
    prediction: AnalysisPrediction | None = None,
) -> list[float]:
    """Percentages in the prose that were not present in the evidence pack."""

    allowed = _percentages(prompt)

    if prediction is not None:
        allowed.extend(
            round(outcome.probability, 2)
            for market in prediction.markets
            for outcome in market.outcomes
        )

    unsupported: set[float] = set()

    for text in analysis_texts(analysis):
        for value in _percentages(text):
            if not any(abs(value - known) <= 1.0 for known in allowed):
                unsupported.add(value)

    return sorted(unsupported)


def states_invented_percentage(
    analysis: MatchAnalysis,
    prompt: str,
    prediction: AnalysisPrediction | None = None,
) -> bool:
    """True when the model quotes a percentage that was not in the evidence.

    The prompt is the single source of truth, so any percentage in the prose
    must be one the model was given (market probabilities, league rates). This
    catches the small model inventing confidence figures while still allowing it
    to quote the supplied numbers.
    """

    return bool(unsupported_percentages(analysis, prompt, prediction))


def prompt_text(
    features: FixtureFeatures,
    prediction: AnalysisPrediction,
    evidence: AnalysisEvidence,
) -> str:
    """Compact plain-text evidence pack.

    Serialising the full JSON context costs roughly 1,400 prompt tokens on a
    CPU-only VPS, and prompt evaluation is the slowest part of the request.
    Plain lines cut that by more than half without dropping any fact the
    analysis needs.
    """

    lines = [
        f"Fixture: {_prompt_safe(features.fixture.home_team)} vs {_prompt_safe(features.fixture.away_team)} "
        f"({_prompt_safe(features.fixture.league)}, source {_prompt_safe(features.fixture.data_source, 40)})",
        _format_team_line(_prompt_safe(features.fixture.home_team), features.home),
        _format_team_line(_prompt_safe(features.fixture.away_team), features.away),
        (
            f"H2H ({features.h2h.matches}): home {features.h2h.home_wins} wins, "
            f"{features.h2h.draws} draws, away {features.h2h.away_wins} wins, "
            f"{_fmt(features.h2h.avg_total_goals)} goals/game "
            f"(home {_fmt(features.h2h.avg_home_goals)}, away {_fmt(features.h2h.avg_away_goals)})"
        ),
        (
            f"League: home goals {_fmt(features.league.avg_home_goals)}, away goals "
            f"{_fmt(features.league.avg_away_goals)}, home win {_fmt(features.league.home_win_rate * 100 if features.league.home_win_rate is not None else None, 0)}%, "
            f"draw {_fmt(features.league.draw_rate * 100 if features.league.draw_rate is not None else None, 0)}%, "
            f"BTTS {_fmt(features.league.btts_rate * 100 if features.league.btts_rate is not None else None, 0)}% "
            f"({features.league.sample_size} matches)"
        ),
    ]

    for code in PROMPT_MARKET_CODES:
        market = next((item for item in prediction.markets if item.code == code), None)
        if market is None or not market.outcomes:
            continue
        limit = 3 if code == "match_result" else (1 if code == "correct_score" else 2)
        top = sorted(market.outcomes, key=lambda outcome: outcome.probability, reverse=True)[:limit]
        outcomes = ", ".join(f"{_prompt_safe(outcome.label, 40)} {outcome.probability:.1f}%" for outcome in top)
        lines.append(f"Model {_prompt_safe(market.name, 40)}: {outcomes}")

    goals = prediction.expected_goals or evidence.expected_goals
    if goals:
        lines.append(
            "Projected goals: "
            f"home {goals.get('home', 0):.2f}, away {goals.get('away', 0):.2f}, "
            f"total {goals.get('total', 0):.2f}"
        )
    else:
        lines.append("Projected goals: unavailable")

    comparison = (
        f"Model comparison: statistical {_format_three(evidence.statistical)}, "
        f"XGBoost {_format_three(evidence.machine_learning)}, "
        f"ensemble {_format_three(evidence.ensemble)}"
    )
    if evidence.disagreement:
        comparison += "; disagreement: " + "; ".join(evidence.disagreement[:2])
    lines.append(comparison)

    missing = evidence.missing_information[:4]
    lines.append(f"Data quality: {evidence.data_quality}.")
    if missing:
        lines.append("Missing: " + "; ".join(missing))
    lines.append(
        "Terms: 1X2 = home/draw/away at full-time; BTTS = both teams score; "
        "Over 2.5 = three or more goals; Double Chance = 1X home or draw, 12 either team, X2 draw or away."
    )

    return "\n".join(lines)


def _clean_text(value: Any, limit: int) -> str:
    if not isinstance(value, str):
        return ""

    text = " ".join(value.split())

    return text[:limit]


def _clean_list(values: Any, limit: int = MAX_LIST_ITEMS, item_limit: int = MAX_LIST_ITEM) -> list[str]:
    if not isinstance(values, list):
        return []

    cleaned: list[str] = []
    for value in values:
        text = _clean_text(value, item_limit)
        if text and text.lower() not in {"none", "n/a", "no disagreement", "none."}:
            cleaned.append(text)
        if len(cleaned) >= limit:
            break

    return cleaned


def sanitise_analysis(
    raw: MatchAnalysis,
    *,
    features: FixtureFeatures,
    prediction: AnalysisPrediction,
    evidence: AnalysisEvidence,
) -> MatchAnalysis:
    """Validate and constrain model prose against trusted application data."""

    valid_codes = {market.code for market in prediction.markets}
    notes: list[AnalysisMarketNote] = []

    for note in raw.market_analysis[:MAX_LIST_ITEMS]:
        assessment = _clean_text(note.assessment, MAX_TEAM_TEXT)
        if not assessment or note.market_code not in valid_codes:
            continue
        supplied = next((market for market in prediction.markets if market.code == note.market_code), None)
        notes.append(
            AnalysisMarketNote(
                market_code=note.market_code,
                market_name=_clean_text(supplied.name if supplied else note.market_name, 120),
                assessment=assessment,
                confidence_note=_clean_text(note.confidence_note, MAX_LIST_ITEM),
            )
        )

    missing = _clean_list(
        list(evidence.missing_information) + list(raw.data_quality.missing_information),
        limit=12,
        item_limit=MAX_LIST_ITEM,
    )
    disagreements = _clean_list(
        list(evidence.disagreement) + list(raw.model_disagreement),
    )

    return MatchAnalysis(
        summary=_clean_text(raw.summary, MAX_SUMMARY),
        team_analysis=raw.team_analysis.model_copy(
            update={
                "home": _clean_text(raw.team_analysis.home, MAX_TEAM_TEXT),
                "away": _clean_text(raw.team_analysis.away, MAX_TEAM_TEXT),
            }
        ),
        market_analysis=notes,
        model_agreement=_clean_text(raw.model_agreement, MAX_TEAM_TEXT),
        model_disagreement=disagreements,
        data_quality=raw.data_quality.model_copy(update={"status": evidence.data_quality, "missing_information": missing}),
        risks=_clean_list(raw.risks),
        recommended_review=bool(raw.recommended_review) or evidence.data_quality == "poor" or prediction.experimental,
        explanation=_clean_text(raw.explanation, MAX_EXPLANATION),
    )


def deterministic_analysis(
    features: FixtureFeatures,
    prediction: AnalysisPrediction,
    evidence: AnalysisEvidence,
) -> MatchAnalysis:
    """Evidence-only analysis used when the LLM is disabled or unavailable."""

    home_name = features.fixture.home_team
    away_name = features.fixture.away_team
    ensemble = evidence.ensemble
    home_stats = _team_snapshot(features.home)
    away_stats = _team_snapshot(features.away)

    if ensemble and ensemble.home is not None and ensemble.draw is not None and ensemble.away is not None:
        result_text = (
            f"The model assigns {ensemble.home:.1f}% to a {home_name} win, {ensemble.draw:.1f}% to the draw "
            f"and {ensemble.away:.1f}% to an {away_name} win."
        )
    else:
        result_text = "The match-result distribution is unavailable."

    summary = (
        f"{home_name} versus {away_name}. {result_text} "
        f"Projected goals: {evidence.expected_goals.get('home', 0):.2f} for {home_name} and "
        f"{evidence.expected_goals.get('away', 0):.2f} for {away_name} "
        f"({evidence.expected_goals.get('total', 0):.2f} total). "
        f"Data quality is {evidence.data_quality}."
    )

    home_position = (
        f" League position {home_stats['standing_position']}."
        if home_stats["standing_position"] is not None
        else ""
    )
    away_position = (
        f" League position {away_stats['standing_position']}."
        if away_stats["standing_position"] is not None
        else ""
    )

    team_analysis = {
        "home": (
            f"{home_name}: {home_stats['goals_for_per_match']:.2f} goals scored and "
            f"{home_stats['goals_against_per_match']:.2f} conceded per match across the last "
            f"{home_stats['matches']} matches. {home_stats['wins']} wins, {home_stats['draws']} draws and "
            f"{home_stats['losses']} defeats.{home_position} "
            f"Home record {home_stats['home_wins']}W {home_stats['home_draws']}D {home_stats['home_losses']}L "
            f"({home_stats['home_goals_for']} scored, {home_stats['home_goals_against']} conceded in "
            f"{home_stats['home_matches']}). Failed to score in {home_stats['failed_to_score']} of those matches."
        ),
        "away": (
            f"{away_name}: {away_stats['goals_for_per_match']:.2f} goals scored and "
            f"{away_stats['goals_against_per_match']:.2f} conceded per match across the last "
            f"{away_stats['matches']} matches. {away_stats['wins']} wins, {away_stats['draws']} draws and "
            f"{away_stats['losses']} defeats.{away_position} "
            f"Away record {away_stats['away_wins']}W {away_stats['away_draws']}D {away_stats['away_losses']}L "
            f"({away_stats['away_goals_for']} scored, {away_stats['away_goals_against']} conceded in "
            f"{away_stats['away_matches']}). Failed to score in {away_stats['failed_to_score']} of those matches."
        ),
    }

    market_notes: list[AnalysisMarketNote] = []
    for market in prediction.markets:
        if not market.outcomes:
            continue
        top = max(market.outcomes, key=lambda outcome: outcome.probability)
        term_key = MARKET_CODE_TERMS.get(market.code)
        definition = MARKET_TERMINOLOGY.get(term_key or "", "No canonical definition is available for this market.")
        market_notes.append(
            AnalysisMarketNote(
                market_code=market.code,
                market_name=market.name,
                assessment=(
                    f"{market.name} is priced at {top.probability:.1f}% for {top.label}. {definition} "
                    "The probability comes from the mathematical goal distribution."
                ),
                confidence_note=f"Model confidence: {top.probability:.1f}%.",
            )
        )
        if len(market_notes) >= 4:
            break

    if evidence.machine_learning is not None and evidence.statistical is not None:
        agreement = (
            "XGBoost and the Dixon-Coles model are close on the match result; "
            "the served probability is the calibrated ensemble."
            if not evidence.disagreement
            else "XGBoost and the Dixon-Coles model disagree on at least one outcome; see the disagreement list."
        )
    else:
        agreement = "The XGBoost layer is inactive or unavailable, so the output is statistical only."

    risks: list[str] = []
    if evidence.data_quality != "good":
        risks.append(f"Data coverage is {evidence.data_quality}; treat the analysis as provisional.")
    if prediction.experimental:
        risks.append("The model is marked experimental because its calibration sample is below the required threshold.")
    if features.fixture.data_source == "demo":
        risks.append("Demo data is present and must not be used for real betting decisions.")
    if not risks:
        risks.append("No structural risk was detected, but probabilities are estimates, not guarantees.")

    return MatchAnalysis(
        summary=summary,
        team_analysis=AnalysisTeamText(**team_analysis),
        market_analysis=market_notes,
        model_agreement=agreement,
        model_disagreement=evidence.disagreement,
        data_quality=AnalysisDataQuality(
            status=evidence.data_quality,  # type: ignore[arg-type]
            missing_information=evidence.missing_information,
        ),
        risks=risks,
        recommended_review=evidence.data_quality == "poor" or prediction.experimental or bool(evidence.disagreement),
        explanation=(
            "Deterministic analysis generated from the verified fixture features and mathematical model output. "
            "No language model contributed to this text."
        ),
    )


def _cache_key(features: FixtureFeatures, prediction: AnalysisPrediction, model: str) -> str:
    digest = hashlib.sha256()
    digest.update(model.encode("utf-8"))
    digest.update(b"\0features\0")
    digest.update(json.dumps(features.model_dump(mode="json"), sort_keys=True, default=str).encode("utf-8"))
    digest.update(b"\0prediction\0")
    digest.update(json.dumps(prediction.model_dump(mode="json"), sort_keys=True, default=str).encode("utf-8"))

    return digest.hexdigest()


async def analyse(payload: AnalysisRequest) -> AnalysisResponse:
    features = payload.features
    prediction = payload.prediction

    # The stored predictions carry the served ensemble. Recompute the two
    # mathematical components so disagreement is measured from source, not from
    # the language model's opinion.
    from app.model_store import load_bundle

    components = prediction_components(features, load_bundle())
    served = _served_vector(prediction)
    if served and served.home is not None and served.draw is not None and served.away is not None:
        ensemble = (served.home / 100, served.draw / 100, served.away / 100)
    else:
        ensemble = tuple(float(value) for value in components.blended_outcomes)

    statistical_outcomes = components.statistical_outcomes
    statistical_expected = (components.statistical_expected_home, components.statistical_expected_away)
    ensemble_expected = (components.expected_home, components.expected_away)

    evidence = build_evidence(
        features,
        prediction,
        statistical_outcomes,
        components.ml_outcomes,
        ensemble,
        statistical_expected,
        ensemble_expected,
    )

    settings = get_ollama_settings()
    meta = AnalysisMeta(model=settings.ollama_model if settings.ollama_enabled else None)

    if not settings.ollama_enabled:
        return AnalysisResponse(
            fixture_id=features.fixture.fixture_id,
            status="disabled",
            source="deterministic",
            generated_at=datetime.now(UTC).isoformat(),
            analysis=deterministic_analysis(features, prediction, evidence),
            evidence=evidence,
            llm=AnalysisMeta(attempted=False, model=None, error_code="disabled"),
        )

    context = prompt_text(features, prediction, evidence)
    user_prompt = (
        "MATCH DATA:\n"
        + context
        + "\n\nTASK: Review the match data above using only those facts. Do not repeat or echo the "
        "input. Write a new analysis. The market probabilities and expected goals are "
        "authoritative; never change them.\n"
        "Return ONE JSON object with exactly these keys: summary (max 25 words), team_analysis "
        "(object with home and away, max 15 words each), market_analysis (array of at most 2 "
        "objects with market_code and assessment), model_agreement (max 15 words), "
        "model_disagreement (array of at most 2 short strings), data_quality (object with status "
        "good|limited|poor and missing_information array), risks (array of at most 2 short "
        "strings), recommended_review (boolean), explanation (max 20 words). Use only the "
        "supplied market codes. Start the response with a summary of the match, not with "
        "fixture data."
    )

    client = OllamaClient(settings)
    meta = meta.model_copy(update={"attempted": True})

    try:
        result = await client.chat_json(
            system=SYSTEM_PROMPT,
            user=user_prompt,
            cache_key=_cache_key(features, prediction, settings.ollama_model),
        )
        raw = MatchAnalysis.model_validate(result.data)
        analysis = sanitise_analysis(
            raw,
            features=features,
            prediction=prediction,
            evidence=evidence,
        )

        if not _has_content(analysis):
            raise OllamaEmptyAnalysis("The model returned an empty analysis.")

        unsupported = unsupported_percentages(analysis, context, prediction)
        if unsupported:
            logger.warning("Ollama analysis quoted unsupported percentage(s): %s", unsupported[:4])
            raise OllamaInventedStat("The model stated a percentage that is not in the evidence.")

        return AnalysisResponse(
            fixture_id=features.fixture.fixture_id,
            status="completed",
            source="qwen",
            generated_at=datetime.now(UTC).isoformat(),
            analysis=analysis,
            evidence=evidence,
            llm=meta.model_copy(
                update={
                    "latency_ms": result.latency_ms,
                    "cached": result.cached,
                    "prompt_tokens": result.prompt_tokens,
                    "completion_tokens": result.completion_tokens,
                }
            ),
        )
    except OllamaInvalidResponse as exc:
        logger.warning("Ollama returned invalid analysis JSON; using deterministic fallback (%s)", exc.code)
        error_code = exc.code
    except OllamaError as exc:
        logger.warning("Ollama analysis unavailable (%s); using deterministic fallback", exc.code)
        error_code = exc.code
    except Exception:
        logger.exception("Unexpected analysis failure; using deterministic fallback")
        error_code = "analysis_error"

    return AnalysisResponse(
        fixture_id=features.fixture.fixture_id,
        status="fallback",
        source="deterministic",
        generated_at=datetime.now(UTC).isoformat(),
        analysis=deterministic_analysis(features, prediction, evidence),
        evidence=evidence,
        llm=meta.model_copy(update={"error_code": error_code}),
    )
