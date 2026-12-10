import 'package:material_ui/material_ui.dart';

import '../../core/widgets/bottom_nav.dart';
import '../../core/widgets/slip_fab.dart';
import '../../state/app_state.dart';
import '../account/account_screen.dart';
import '../analyzer/analyzer_screen.dart';
import '../builder/builder_screen.dart';
import '../home/home_screen.dart';
import '../matches/matches_screen.dart';
import '../results/results_screen.dart';

class AppShell extends StatefulWidget {
  const AppShell({super.key});

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  int _index = 0;

  void _select(int index) {
    if (_index == index) {
      return;
    }
    setState(() => _index = index);
  }

  void _openBuilder() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (routeContext) => BuilderScreen(
          onClose: () => Navigator.of(routeContext).pop(),
          onBrowse: () {
            Navigator.of(routeContext).pop();
            _select(1);
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);

    return PopScope(
      canPop: _index == 0,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && _index != 0) {
          _select(0);
        }
      },
      child: Scaffold(
        body: SafeArea(
          bottom: false,
          child: IndexedStack(
            index: _index,
            children: <Widget>[
              HomeScreen(onOpenTab: _select, onOpenBuilder: _openBuilder),
              const MatchesScreen(),
              const AnalyzerScreen(embedded: true),
              const ResultsScreen(),
              const AccountScreen(),
            ],
          ),
        ),
        floatingActionButton: _index == 2
            ? null
            : SlipFab(
                key: const Key('slip-fab'),
                count: state.selections.length,
                onPressed: _openBuilder,
              ),
        floatingActionButtonLocation: FloatingActionButtonLocation.endFloat,
        bottomNavigationBar: BetlyBottomNav(index: _index, onSelect: _select),
      ),
    );
  }
}
