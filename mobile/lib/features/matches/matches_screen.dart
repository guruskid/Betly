import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/data_status_banner.dart';
import '../../core/widgets/auth_prompt.dart';
import '../../core/widgets/filter_chip.dart';
import '../../core/widgets/fixture_tile.dart';
import '../../core/widgets/membership_banner.dart';
import '../../core/widgets/screen_header.dart';
import '../../core/widgets/section_header.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import '../match/match_detail_screen.dart';

enum _DateFilter {
  all('All'),
  today('Today'),
  tomorrow('Tomorrow'),
  weekend('Weekend');

  const _DateFilter(this.label);

  final String label;
}

class MatchesScreen extends StatefulWidget {
  const MatchesScreen({super.key});

  @override
  State<MatchesScreen> createState() => _MatchesScreenState();
}

class _MatchesScreenState extends State<MatchesScreen> {
  final TextEditingController _search = TextEditingController();
  _DateFilter _dateFilter = _DateFilter.all;
  String? _leagueShortName;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  List<FixtureView> _filtered(List<FixtureView> source) {
    final query = _search.text.trim().toLowerCase();
    return source.where((view) {
      final fixture = view.fixture;

      // Started games live on the dedicated Live tab, never in the
      // prediction table.
      if (!fixture.isOpenForPredictions) {
        return false;
      }

      final matchesQuery =
          query.isEmpty ||
          fixture.homeTeam.name.toLowerCase().contains(query) ||
          fixture.awayTeam.name.toLowerCase().contains(query) ||
          fixture.league.name.toLowerCase().contains(query) ||
          fixture.league.shortName.toLowerCase().contains(query);

      final matchesLeague =
          _leagueShortName == null ||
          fixture.league.shortName == _leagueShortName;

      final matchesDate = switch (_dateFilter) {
        _DateFilter.all => true,
        _DateFilter.today => fixture.isToday,
        _DateFilter.tomorrow => fixture.isTomorrow,
        _DateFilter.weekend => fixture.isWeekend,
      };

      return matchesQuery && matchesLeague && matchesDate;
    }).toList()..sort((a, b) => a.fixture.kickoff.compareTo(b.fixture.kickoff));
  }

  void _addToSlip(FixtureView view) {
    final state = AppScope.read(context);
    final pick = view.topPick;
    if (pick == null) {
      return;
    }
    if (!state.isFixtureInSlip(view.fixture.id) &&
        state.selections.length >= state.maxSelections) {
      showPlanPrompt(
        context,
        message:
            'The ${state.isPro ? 'current' : 'free'} plan allows '
            '${state.maxSelections} slip selections. Upgrade to add more.',
      );
      return;
    }
    final added = state.addSelection(view.fixture, pick);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text(
            added
                ? '${pick.outcomeLabel} added · ${state.selections.length} in slip'
                : 'One market per fixture — open the analysis to change the pick.',
          ),
          duration: const Duration(milliseconds: 1900),
        ),
      );
  }

  void _openFixture(FixtureView view) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => MatchDetailScreen(view: view)),
    );
  }

  Future<void> _openLeagueFilter(List<FixtureView> all) async {
    final leagues = <String, String>{
      for (final view in all)
        view.fixture.league.shortName: view.fixture.league.name,
    };
    final selected = await showModalBottomSheet<String?>(
      context: context,
      showDragHandle: true,
      builder: (context) {
        final colors = context.colors;
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 12),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  'Filter by league',
                  style: Theme.of(context).textTheme.headlineSmall
                      ?.copyWith(fontSize: 18),
                ),
                const SizedBox(height: 12),
                _LeagueOption(
                  label: 'All leagues',
                  count: all.length,
                  selected: _leagueShortName == null,
                  onTap: () => Navigator.of(context).pop('__all__'),
                ),
                for (final entry in leagues.entries)
                  _LeagueOption(
                    label: entry.value,
                    count: all
                        .where(
                          (view) => view.fixture.league.shortName == entry.key,
                        )
                        .length,
                    selected: _leagueShortName == entry.key,
                    onTap: () => Navigator.of(context).pop(entry.key),
                  ),
                const SizedBox(height: 8),
                Text(
                  'Filters apply instantly to the fixture list.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    color: colors.muted,
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );

    if (selected == null) {
      return;
    }
    setState(() {
      _leagueShortName = selected == '__all__' ? null : selected;
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final filtered = _filtered(state.fixtures);

    return RefreshIndicator(
      onRefresh: state.refresh,
      child: CustomScrollView(
        slivers: <Widget>[
          const SliverToBoxAdapter(child: DataStatusBanner(compact: true)),
          const SliverToBoxAdapter(child: MembershipBanner()),
          SliverToBoxAdapter(
            child: ScreenHeader(
              eyebrow: 'All upcoming fixtures',
              title: 'Predictions',
              subtitle:
                  '${filtered.length} of ${state.fixtures.length} fixtures · '
                  '${state.dataMode == 'live'
                      ? 'live data'
                      : state.dataMode == 'cached'
                      ? 'saved data'
                      : 'demo data'}',
              trailing: HeaderIconButton(
                icon: Icons.tune_rounded,
                showDot: _leagueShortName != null,
                tooltip: 'Filter by league',
                onTap: () => _openLeagueFilter(state.fixtures),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              child: TextField(
                controller: _search,
                onChanged: (_) => setState(() {}),
                textInputAction: TextInputAction.search,
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(color: colors.ink, fontWeight: FontWeight.w500),
                decoration: InputDecoration(
                  hintText: 'Search team or league',
                  prefixIcon: const Icon(Icons.search_rounded, size: 19),
                  suffixIcon: _search.text.isEmpty
                      ? null
                      : IconButton(
                          icon: const Icon(Icons.close_rounded, size: 17),
                          onPressed: () {
                            _search.clear();
                            setState(() {});
                          },
                        ),
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: SizedBox(
              height: 52,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                itemCount: _DateFilter.values.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (context, index) {
                  final filter = _DateFilter.values[index];
                  return BetlyFilterChip(
                    label: filter.label,
                    selected: _dateFilter == filter,
                    onTap: () => setState(() => _dateFilter = filter),
                  );
                },
              ),
            ),
          ),
          if (_leagueShortName != null)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                child: Row(
                  children: <Widget>[
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: colors.brandSoft,
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Text(
                            _leagueShortName!,
                            style: TextStyle(
                              fontFamily: AppTheme.monoFamily,
                              fontSize: 9.5,
                              fontWeight: FontWeight.w600,
                              letterSpacing: 0.5,
                              color: colors.brand,
                            ),
                          ),
                          const SizedBox(width: 6),
                          GestureDetector(
                            onTap: () =>
                                setState(() => _leagueShortName = null),
                            child: Icon(
                              Icons.close_rounded,
                              size: 13,
                              color: colors.brand,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const Spacer(),
                    Text(
                      'Sorted by kick-off',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8.5,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          if (filtered.isEmpty)
            const SliverFillRemaining(
              hasScrollBody: false,
              child: EmptyState(
                icon: Icons.search_off_rounded,
                title: 'No fixtures found',
                message:
                    'Try a different team, league or date window. The card updates '
                    'as soon as predictions settle.',
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 104),
              sliver: SliverList.separated(
                itemCount: filtered.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final view = filtered[index];
                  final previous = index == 0 ? null : filtered[index - 1];
                  final showDayLabel =
                      previous == null ||
                      !_sameDay(previous.fixture.kickoff, view.fixture.kickoff);
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      if (showDayLabel) ...<Widget>[
                        Padding(
                          padding: EdgeInsets.only(
                            top: index == 0 ? 0 : 10,
                            bottom: 9,
                          ),
                          child: Row(
                            children: <Widget>[
                              Text(
                                _dayLabel(view.fixture.kickoff),
                                style: TextStyle(
                                  fontFamily: AppTheme.monoFamily,
                                  fontSize: 9,
                                  fontWeight: FontWeight.w600,
                                  letterSpacing: 1,
                                  color: colors.muted,
                                ),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Container(height: 1, color: colors.line),
                              ),
                            ],
                          ),
                        ),
                      ] else
                        const SizedBox(height: 0),
                      FixtureTile(
                        view: view,
                        showDay: false,
                        inSlip: state.isFixtureInSlip(view.fixture.id),
                        onAdd: view.topPick == null
                            ? null
                            : () => _addToSlip(view),
                        onTap: () => _openFixture(view),
                      ),
                    ],
                  );
                },
              ),
            ),
        ],
      ),
    );
  }

  bool _sameDay(DateTime a, DateTime b) =>
      a.year == b.year && a.month == b.month && a.day == b.day;

  String _dayLabel(DateTime date) {
    final fixtureView = DateTime.now();
    if (_sameDay(date, fixtureView)) {
      return 'TODAY · ${Fmt.shortDate(date).toUpperCase()}';
    }
    final tomorrow = fixtureView.add(const Duration(days: 1));
    if (_sameDay(date, tomorrow)) {
      return 'TOMORROW · ${Fmt.shortDate(date).toUpperCase()}';
    }
    return Fmt.shortDate(date).toUpperCase();
  }
}

class _LeagueOption extends StatelessWidget {
  const _LeagueOption({
    required this.label,
    required this.count,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final int count;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 11, horizontal: 4),
        child: Row(
          children: <Widget>[
            Expanded(
              child: Text(
                label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 14,
                  fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                  color: colors.ink,
                ),
              ),
            ),
            Text(
              '$count',
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 10,
                color: colors.muted,
              ),
            ),
            const SizedBox(width: 10),
            Container(
              height: 18,
              width: 18,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: selected ? colors.brand : Colors.transparent,
                border: Border.all(
                  color: selected ? colors.brand : colors.lineStrong,
                ),
              ),
              child: selected
                  ? Icon(Icons.check_rounded, size: 11, color: colors.onBrand)
                  : null,
            ),
          ],
        ),
      ),
    );
  }
}
