import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_band.dart';
import '../../core/widgets/brand_mark.dart';
import '../account/login_screen.dart';
import '../../state/app_state.dart';

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({super.key});

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  final PageController _controller = PageController();
  int _page = 0;
  bool _finishing = false;

  static const _pageCount = 3;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _finish({required bool signIn}) async {
    if (_finishing) {
      return;
    }
    setState(() => _finishing = true);
    final navigator = Navigator.of(context, rootNavigator: true);
    await AppScope.read(context).completeOnboarding();
    if (!mounted) {
      return;
    }
    if (signIn) {
      await navigator.push(
        MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
      );
    }
  }

  void _next() {
    if (_page == _pageCount - 1) {
      _finish(signIn: false);
      return;
    }
    _controller.nextPage(
      duration: const Duration(milliseconds: 320),
      curve: Curves.easeOutCubic,
    );
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final isLast = _page == _pageCount - 1;

    return Scaffold(
      body: SafeArea(
        child: Column(
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 12, 0),
              child: Row(
                children: <Widget>[
                  const BrandLockup(size: 32, showTagline: true),
                  const Spacer(),
                  TextButton(
                    onPressed: _finishing ? null : () => _finish(signIn: false),
                    child: const Text('Skip'),
                  ),
                ],
              ),
            ),
            Expanded(
              child: PageView(
                controller: _controller,
                onPageChanged: (page) => setState(() => _page = page),
                children: const <Widget>[
                  _OnboardingPage(
                    eyebrow: 'WELCOME TO BETLY',
                    title: 'Probabilities,\nnot guesswork.',
                    body:
                        'Fourteen sport markets modelled before kick-off, '
                        'published with the reasoning attached and settled in '
                        'public.',
                    child: _DeskArt(),
                  ),
                  _OnboardingPage(
                    eyebrow: 'READ THE CARD',
                    title: 'Every market,\nin one place.',
                    body:
                        'Open any match to see the model probability, the '
                        'bookmaker implied chance and the value edge. The '
                        'published pick always follows the model favourite; '
                        'add the pick you want to your slip.',
                    child: _BoardArt(),
                  ),
                  _OnboardingPage(
                    eyebrow: 'BUILD YOUR SLIP',
                    title: 'Your slip,\nyour stake.',
                    body:
                        'Choose Bet9ja, BetKing or SportyBet, set your own '
                        'stake and request the code. A code is displayed only '
                        'when the bookmaker confirms it.',
                    child: _SlipArt(),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 4, 22, 20),
              child: Column(
                children: <Widget>[
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: <Widget>[
                      for (var index = 0; index < _pageCount; index++)
                        AnimatedContainer(
                          duration: const Duration(milliseconds: 220),
                          margin: const EdgeInsets.symmetric(horizontal: 3),
                          height: 6,
                          width: index == _page ? 20 : 6,
                          decoration: BoxDecoration(
                            color: index == _page ? colors.brand : colors.lineStrong,
                            borderRadius: BorderRadius.circular(3),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 18),
                  if (isLast) ...<Widget>[
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: _finishing ? null : () => _finish(signIn: false),
                        child: const Text('Explore as guest'),
                      ),
                    ),
                    const SizedBox(height: 4),
                    TextButton(
                      onPressed: _finishing ? null : () => _finish(signIn: true),
                      child: const Text('Already a member? Sign in'),
                    ),
                  ] else ...<Widget>[
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: _finishing ? null : _next,
                        child: const Text('Continue'),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Probabilities are estimates. Bet responsibly · 18+',
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 8,
                        fontWeight: FontWeight.w500,
                        letterSpacing: 0.5,
                        color: colors.faint,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _OnboardingPage extends StatelessWidget {
  const _OnboardingPage({
    required this.eyebrow,
    required this.title,
    required this.body,
    required this.child,
  });

  final String eyebrow;
  final String title;
  final String body;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(22, 16, 22, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SizedBox(height: 220, child: child),
          const SizedBox(height: 26),
          Text(
            eyebrow,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 1.3,
              color: colors.brand,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            title,
            style: text.displaySmall?.copyWith(
              fontSize: 30,
              height: 1.04,
              letterSpacing: -1.2,
            ),
          ),
          const SizedBox(height: 10),
          Text(
            body,
            style: text.bodyMedium?.copyWith(
              fontSize: 12.5,
              height: 1.6,
              color: colors.muted,
            ),
          ),
        ],
      ),
    );
  }
}

class _DeskArt extends StatelessWidget {
  const _DeskArt();

  @override
  Widget build(BuildContext context) {
    return BrandBand(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Container(
                height: 6,
                width: 6,
                decoration: const BoxDecoration(
                  color: Color(0xFF9DE3BC),
                  shape: BoxShape.circle,
                ),
              ),
              const SizedBox(width: 6),
              Text(
                'MODEL ONLINE',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1,
                  color: const Color(0xFFF6F4EC).withValues(alpha: 0.6),
                ),
              ),
              const Spacer(),
              Text(
                'SAMPLE DATA',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1,
                  color: const Color(0xFFE4C98F).withValues(alpha: 0.9),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            'Prediction desk',
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 24,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.9,
              color: const Color(0xFFF6F4EC),
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: <Widget>[
              _ArtStat(value: '68.4%', label: 'Accuracy'),
              _ArtDivider(),
              _ArtStat(value: '1,248', label: 'Settled'),
              _ArtDivider(),
              _ArtStat(value: '12', label: 'Pending'),
            ],
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Row(
              children: <Widget>[
                Text(
                  'Arsenal vs Liverpool',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    fontWeight: FontWeight.w600,
                    color: const Color(0xFFF6F4EC),
                  ),
                ),
                const Spacer(),
                Text(
                  '61% · BTTS',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w600,
                    color: const Color(0xFF9DE3BC),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _BoardArt extends StatelessWidget {
  const _BoardArt();

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            'MATCH RESULT',
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 1,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 14),
          _ArtMarketRow(label: 'Home win', value: 73, accent: colors.brand),
          const SizedBox(height: 12),
          _ArtMarketRow(
            label: 'Draw',
            value: 16,
            accent: colors.amber,
          ),
          const SizedBox(height: 12),
          _ArtMarketRow(
            label: 'Away win',
            value: 11,
            accent: colors.faint,
          ),
          const SizedBox(height: 14),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 12),
          Row(
            children: <Widget>[
              Icon(
                Icons.auto_awesome_rounded,
                size: 14,
                color: colors.brand,
              ),
              const SizedBox(width: 6),
              Text(
                'Model lean · Home win',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 10.5,
                  fontWeight: FontWeight.w600,
                  color: colors.inkSoft,
                ),
              ),
              const Spacer(),
              Text(
                'High',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8.5,
                  fontWeight: FontWeight.w600,
                  color: colors.brand,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _SlipArt extends StatelessWidget {
  const _SlipArt();

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Text(
                'BET SLIP',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8.5,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1,
                  color: colors.muted,
                ),
              ),
              const Spacer(),
              Text(
                '3 selections',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8.5,
                  color: colors.faint,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          for (final line in <(String, String, String)>[
            ('Man City vs Brighton', 'Man City win', '65%'),
            ('Bayern vs Dortmund', 'Over 2.5', '69%'),
            ('Ajax vs PSV', 'BTTS · Yes', '63%'),
          ]) ...<Widget>[
            Row(
              children: <Widget>[
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Text(
                        line.$1,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 10.5,
                          fontWeight: FontWeight.w600,
                          color: colors.ink,
                        ),
                      ),
                      Text(
                        line.$2,
                        style: TextStyle(
                          fontFamily: AppTheme.bodyFamily,
                          fontSize: 9,
                          color: colors.muted,
                        ),
                      ),
                    ],
                  ),
                ),
                Text(
                  line.$3,
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9.5,
                    fontWeight: FontWeight.w600,
                    color: colors.brand,
                  ),
                ),
              ],
            ),
            if (line != ('Ajax vs PSV', 'BTTS · Yes', '63%'))
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Container(height: 1, color: colors.line),
              ),
          ],
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(vertical: 10),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: <Color>[colors.brand, colors.brandDeep],
              ),
              borderRadius: BorderRadius.circular(10),
            ),
            alignment: Alignment.center,
            child: Text(
              '28.0% combined probability',
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 9.5,
                fontWeight: FontWeight.w600,
                color: colors.onBrand,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ArtStat extends StatelessWidget {
  const _ArtStat({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            value,
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 15,
              fontWeight: FontWeight.w600,
              color: const Color(0xFFF6F4EC),
            ),
          ),
          const SizedBox(height: 3),
          Text(
            label.toUpperCase(),
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 7,
              fontWeight: FontWeight.w600,
              letterSpacing: 0.7,
              color: const Color(0xFFF6F4EC).withValues(alpha: 0.45),
            ),
          ),
        ],
      ),
    );
  }
}

class _ArtDivider extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 20,
      width: 1,
      margin: const EdgeInsets.symmetric(horizontal: 10),
      color: Colors.white.withValues(alpha: 0.12),
    );
  }
}

class _ArtMarketRow extends StatelessWidget {
  const _ArtMarketRow({
    required this.label,
    required this.value,
    required this.accent,
  });

  final String label;
  final double value;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      children: <Widget>[
        SizedBox(
          width: 74,
          child: Text(
            label,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10.5,
              color: colors.inkSoft,
            ),
          ),
        ),
        Expanded(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(2),
            child: LinearProgressIndicator(
              value: value / 100,
              minHeight: 4,
              backgroundColor: colors.surfaceSunken,
              color: accent,
            ),
          ),
        ),
        const SizedBox(width: 8),
        SizedBox(
          width: 34,
          child: Text(
            '${value.toStringAsFixed(0)}%',
            textAlign: TextAlign.right,
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 9.5,
              fontWeight: FontWeight.w600,
              color: colors.ink,
            ),
          ),
        ),
      ],
    );
  }
}
