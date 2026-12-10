import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../utils/formatters.dart';
import 'team_badge.dart';

/// A compact pair of club crests for slip selection rows.
class FixtureCrests extends StatelessWidget {
  const FixtureCrests({super.key, required this.fixture, this.size = BadgeSize.xs});

  final Fixture fixture;
  final BadgeSize size;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        TeamBadge(
          teamName: fixture.homeTeam.shortName,
          logoUrl: fixture.homeTeam.logoUrl,
          assetSlug: clubSlug(fixture.homeTeam.name),
          size: size,
        ),
        const SizedBox(width: 3),
        TeamBadge(
          teamName: fixture.awayTeam.shortName,
          logoUrl: fixture.awayTeam.logoUrl,
          assetSlug: clubSlug(fixture.awayTeam.name),
          size: size,
        ),
      ],
    );
  }
}
