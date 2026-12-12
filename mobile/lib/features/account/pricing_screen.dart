import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/pills.dart';
import '../../core/widgets/screen_header.dart';
import '../../data/app_exception.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import 'checkout_webview_screen.dart';
import 'login_screen.dart';
import 'transactions_screen.dart';

class PricingScreen extends StatefulWidget {
  const PricingScreen({super.key});

  @override
  State<PricingScreen> createState() => _PricingScreenState();
}

class _PricingScreenState extends State<PricingScreen> {
  bool _paying = false;
  bool _cancelling = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      final state = AppScope.read(context);
      if (state.plans.isEmpty) {
        state.loadPlans();
      }
    });
  }

  Future<void> _signIn() async {
    await Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => const LoginScreen()));
  }

  Future<void> _upgrade(Plan plan) async {
    final state = AppScope.read(context);
    if (plan.isFree) {
      if (!state.isSignedIn) {
        await _signIn();
        return;
      }
      if (!state.isPro) {
        _showMessage(
          ScaffoldMessenger.of(context),
          'You are already on the Free plan.',
        );
        return;
      }
      if (state.cancelAtPeriodEnd) {
        _showMessage(
          ScaffoldMessenger.of(context),
          'Your plan is already scheduled to switch to Free at the end of the paid period.',
        );
        return;
      }
      await _cancelAutoRenew(toFree: true);
      return;
    }
    if (!state.isSignedIn) {
      await _signIn();
      return;
    }
    if (plan.name.toLowerCase() == state.planName.toLowerCase()) {
      return;
    }

    final colors = context.colors;
    final pay = await showModalBottomSheet<bool>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                state.isPro
                    ? 'Switch to ${plan.name}'
                    : 'Upgrade to ${plan.name}',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 8),
              Text(
                state.isPro
                    ? 'This switch takes effect as soon as the payment is '
                          'confirmed. Your ${state.planName} plan ends '
                          'immediately and unused time is not refunded. '
                          'Auto-renew on the old plan is turned off.'
                    : 'Secure checkout opens in the app. Card, bank transfer '
                          'and mobile money are handled by our payment '
                          'partners; the app activates the plan as soon as the '
                          'payment is confirmed.',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 12.5,
                  height: 1.55,
                  color: colors.muted,
                ),
              ),
              const SizedBox(height: 14),
              _FeatureLine(
                text: '${plan.maxSelections} selections on every slip',
              ),
              _FeatureLine(
                text: plan.isFree
                    ? 'Core prediction markets'
                    : 'All 14 markets',
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: () => Navigator.of(context).pop(true),
                  child: Text('Pay ${plan.priceLabel}'),
                ),
              ),
              const SizedBox(height: 6),
              Text(
                'Your card details are entered only on the payment page. '
                'Betly never stores them.',
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 9.5,
                  height: 1.4,
                  color: colors.faint,
                ),
              ),
            ],
          ),
        ),
      ),
    );

    if (pay == true && mounted) {
      await _startPayment(plan);
    }
  }

  Future<void> _startPayment(Plan plan) async {
    if (_paying) {
      return;
    }
    final state = AppScope.read(context);
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _paying = true);
    CheckoutSession session;
    try {
      session = await state.startCheckout(plan);
    } on AppException catch (error) {
      if (mounted) {
        setState(() => _paying = false);
      }
      _showMessage(messenger, error.message);
      return;
    }

    if (!mounted) {
      return;
    }
    setState(() => _paying = false);

    final outcome = await Navigator.of(context).push<CheckoutOutcome>(
      MaterialPageRoute<CheckoutOutcome>(
        builder: (_) => CheckoutWebViewScreen(session: session),
      ),
    );

    if (!mounted || outcome == null || outcome == CheckoutOutcome.cancelled) {
      return;
    }

    setState(() => _paying = true);
    try {
      CheckoutResult? result;
      for (var attempt = 0; attempt < 4; attempt++) {
        result = await state.verifyCheckout(session.reference);
        if (!mounted) {
          return;
        }
        if (result.successful || !result.pending) {
          break;
        }
        await Future<void>.delayed(const Duration(seconds: 2));
      }
      if (result == null || !mounted) {
        return;
      }
      if (result.successful) {
        messenger.hideCurrentSnackBar();
        await _showConfirmation(result, session);
      } else {
        _showMessage(
          messenger,
          result.pending
              ? 'Payment is still pending. If you paid by bank transfer, it can '
                    'take a minute — reopen Plans to check again.'
              : result.message,
        );
      }
    } on AppException catch (error) {
      _showMessage(messenger, error.message);
    } finally {
      if (mounted) {
        setState(() => _paying = false);
      }
    }
  }

  Future<void> _showConfirmation(
    CheckoutResult result,
    CheckoutSession session,
  ) async {
    if (!mounted) {
      return;
    }
    final colors = context.colors;
    final viewPayments = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (context) {
        return AlertDialog(
          icon: Container(
            height: 52,
            width: 52,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: colors.brandSoft,
            ),
            child: Icon(Icons.check_rounded, size: 26, color: colors.brand),
          ),
          title: const Text('Payment confirmed'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                result.message,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 12,
                  height: 1.5,
                  color: colors.muted,
                ),
              ),
              const SizedBox(height: 14),
              _ConfirmationRow(label: 'Plan', value: session.planName),
              _ConfirmationRow(
                label: 'Amount',
                value:
                    '${session.currency} ${session.amount.toStringAsFixed(2)}',
              ),
              _ConfirmationRow(label: 'Reference', value: session.reference),
            ],
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: const Text('Done'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: const Text('View payments'),
            ),
          ],
        );
      },
    );

    if (viewPayments == true && mounted) {
      await Navigator.of(context).push(
        MaterialPageRoute<void>(builder: (_) => const TransactionsScreen()),
      );
    }
  }

  Future<void> _cancelAutoRenew({bool toFree = false}) async {
    final state = AppScope.read(context);
    final messenger = ScaffoldMessenger.of(context);
    final endsAt = state.planEndsAt?.split('T').first;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(
          toFree ? 'Switch to Free at period end?' : 'Turn off auto-renew?',
        ),
        content: Text(
          toFree
              ? 'You keep access until ${endsAt ?? 'the end of the period you already paid for'}. '
                    'After that your account moves to the Free plan and the card will not be charged again.'
              : 'You will keep access until the end of the period you already paid for. '
                    'The card will not be charged again.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(toFree ? 'Keep paid plan' : 'Keep auto-renew'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(toFree ? 'Switch to Free' : 'Turn off'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    setState(() => _cancelling = true);
    try {
      await state.cancelSubscription();
      _showMessage(
        messenger,
        toFree
            ? 'Your plan will switch to Free at the end of the paid period.'
            : 'Auto-renew is off. Your access continues until the paid period ends.',
      );
    } on AppException catch (error) {
      _showMessage(messenger, error.message);
    } finally {
      if (mounted) {
        setState(() => _cancelling = false);
      }
    }
  }

  void _showMessage(ScaffoldMessengerState messenger, String message) {
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(content: Text(message), duration: const Duration(seconds: 4)),
      );
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;

    return Scaffold(
      body: SafeArea(
        child: CustomScrollView(
          slivers: <Widget>[
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 0),
                child: Row(
                  children: <Widget>[
                    HeaderIconButton(
                      icon: Icons.arrow_back_rounded,
                      onTap: () => Navigator.of(context).pop(),
                    ),
                    const Spacer(),
                    const BrandLockup(size: 30),
                  ],
                ),
              ),
            ),
            const SliverToBoxAdapter(
              child: ScreenHeader(
                eyebrow: 'Membership',
                title: 'Plans',
                subtitle: 'Every slip and market is checked against your active plan.',
                padding: EdgeInsets.fromLTRB(20, 18, 20, 0),
              ),
            ),
            if (_paying)
              const SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.only(top: 12),
                  child: LinearProgressIndicator(minHeight: 2),
                ),
              ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                child: AppCard(
                  padding: const EdgeInsets.all(14),
                  child: Row(
                    children: <Widget>[
                      Container(
                        height: 34,
                        width: 34,
                        decoration: BoxDecoration(
                          color: colors.brandSoft,
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Icon(
                          state.isSignedIn
                              ? Icons.verified_user_outlined
                              : Icons.person_outline_rounded,
                          size: 17,
                          color: colors.brand,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Text(
                              state.isSignedIn
                                  ? state.planName
                                  : 'Guest access',
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                                color: colors.ink,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              state.isSignedIn
                                  ? state.userEmail ?? ''
                                  : 'Sign in to link a plan to this device.',
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 10,
                                color: colors.muted,
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (!state.isSignedIn)
                        TextButton(
                          onPressed: _signIn,
                          child: const Text('Sign in'),
                        ),
                    ],
                  ),
                ),
              ),
            ),
            if (state.isSignedIn &&
                state.isPro &&
                (state.autoRenew || state.cancelAtPeriodEnd))
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
                  child: AppCard(
                    padding: const EdgeInsets.all(14),
                    child: Row(
                      children: <Widget>[
                        Icon(
                          state.cancelAtPeriodEnd
                              ? Icons.event_available_outlined
                              : Icons.autorenew_rounded,
                          size: 18,
                          color: colors.brand,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              Text(
                                state.cancelAtPeriodEnd
                                    ? 'Auto-renew is off'
                                    : 'Auto-renew is on',
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700,
                                  color: colors.ink,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                state.planEndsAt == null
                                    ? 'Manage renewal from this screen.'
                                    : state.cancelAtPeriodEnd
                                    ? 'Access ends ${state.planEndsAt!.split('T').first}.'
                                    : 'Next charge ${state.planEndsAt!.split('T').first}.',
                                style: TextStyle(
                                  fontFamily: AppTheme.bodyFamily,
                                  fontSize: 10,
                                  color: colors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (state.autoRenew && !state.cancelAtPeriodEnd)
                          TextButton(
                            onPressed: _cancelling ? null : _cancelAutoRenew,
                            child: Text(_cancelling ? 'Saving...' : 'Turn off'),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            if (state.plansLoading && state.plans.isEmpty)
              const SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.all(32),
                  child: Center(child: CircularProgressIndicator()),
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                sliver: SliverList.separated(
                  itemCount: state.plans.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (context, index) {
                    final plan = state.plans[index];
                    final current =
                        state.isSignedIn &&
                        plan.name.toLowerCase() == state.planName.toLowerCase();
                    double? currentPrice;
                    for (final item in state.plans) {
                      if (item.name.toLowerCase() ==
                          state.planName.toLowerCase()) {
                        currentPrice = item.price;
                        break;
                      }
                    }
                    final actionLabel = plan.isFree
                        ? state.isPro
                              ? state.cancelAtPeriodEnd
                                    ? 'Free at period end'
                                    : 'Switch to Free'
                              : 'Included'
                        : state.isPro
                        ? (currentPrice != null && plan.price < currentPrice
                              ? 'Downgrade'
                              : 'Upgrade')
                        : 'Upgrade';
                    return _PlanCard(
                      plan: plan,
                      current: current,
                      actionLabel: actionLabel,
                      onTap: _paying ? null : () => _upgrade(plan),
                    );
                  },
                ),
              ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                child: InfoBanner(
                  icon: Icons.info_outline_rounded,
                  message:
                      'Demo accounts — Pro: demo@betly.test / Demo@12345 · '
                      'Free: free@betly.test / Free@12345. Use both to see the '
                      'market and selection restrictions.',
                ),
              ),
            ),
            const SliverToBoxAdapter(child: SizedBox(height: 28)),
          ],
        ),
      ),
    );
  }
}

class _PlanCard extends StatelessWidget {
  const _PlanCard({
    required this.plan,
    required this.current,
    required this.actionLabel,
    required this.onTap,
  });

  final Plan plan;
  final bool current;
  final String actionLabel;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

    return AppCard(
      padding: const EdgeInsets.all(15),
      borderColor: current ? colors.brand.withValues(alpha: 0.4) : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  plan.name,
                  style: text.titleMedium?.copyWith(fontSize: 14),
                ),
              ),
              if (current)
                Pill(
                  label: 'Current',
                  foreground: colors.brand,
                  background: colors.brandSoft,
                  compact: true,
                )
              else
                Text(
                  plan.priceLabel,
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9.5,
                    fontWeight: FontWeight.w600,
                    color: colors.inkSoft,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 5),
          Text(
            plan.description,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10.5,
              height: 1.5,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              _FeatureLine(
                text: '${plan.maxSelections} selections',
                compact: true,
              ),
              const SizedBox(width: 12),
              _FeatureLine(
                text: plan.isFree ? 'Core markets' : 'All 14 markets',
                compact: true,
              ),
            ],
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: current
                ? OutlinedButton(
                    onPressed: null,
                    child: const Text('Current plan'),
                  )
                : FilledButton(onPressed: onTap, child: Text(actionLabel)),
          ),
        ],
      ),
    );
  }
}

class _ConfirmationRow extends StatelessWidget {
  const _ConfirmationRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SizedBox(
            width: 74,
            child: Text(
              label,
              style: TextStyle(
                fontFamily: AppTheme.bodyFamily,
                fontSize: 10.5,
                color: colors.muted,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value,
              textAlign: TextAlign.right,
              style: TextStyle(
                fontFamily: AppTheme.monoFamily,
                fontSize: 10.5,
                fontWeight: FontWeight.w600,
                color: colors.ink,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _FeatureLine extends StatelessWidget {
  const _FeatureLine({required this.text, this.compact = false});
  final String text;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        Icon(Icons.check_rounded, size: 13, color: colors.brand),
        const SizedBox(width: 4),
        Text(
          text,
          style: TextStyle(
            fontFamily: AppTheme.bodyFamily,
            fontSize: compact ? 9.5 : 11,
            color: colors.inkSoft,
          ),
        ),
      ],
    );
  }
}
