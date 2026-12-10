import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/screen_header.dart';
import '../../state/app_state.dart';
import 'login_screen.dart';
import 'pricing_screen.dart';
import 'account_editor_screens.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen({super.key});

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

    return CustomScrollView(
      slivers: <Widget>[
        const SliverToBoxAdapter(
          child: ScreenHeader(
            eyebrow: 'Membership',
            title: 'Account',
            subtitle: 'Your plan, preferences and safer-play controls.',
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.all(15),
              child: Column(
                children: <Widget>[
                  Row(
                    children: <Widget>[
                      Container(
                        height: 50,
                        width: 50,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          gradient: LinearGradient(
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                            colors: <Color>[colors.brandDeep, colors.brand],
                          ),
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          state.isSignedIn
                              ? Fmt.initials(state.userName!)
                              : '?',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 16,
                            fontWeight: FontWeight.w600,
                            color: colors.onBrand,
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Text(
                              state.isSignedIn
                                  ? state.userName!
                                  : 'Guest member',
                              style: text.titleMedium?.copyWith(fontSize: 15),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              state.isSignedIn
                                  ? state.userEmail!
                                  : 'Browsing without an account',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: text.bodySmall?.copyWith(
                                fontSize: 10.5,
                                color: colors.muted,
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (state.isSignedIn)
                        IconButton(
                          tooltip: 'Edit profile',
                          onPressed: () => _openProfileEditor(context),
                          icon: Icon(
                            Icons.edit_outlined,
                            size: 18,
                            color: colors.brand,
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Container(height: 1, color: colors.line),
                  const SizedBox(height: 10),
                  Row(
                    children: <Widget>[
                      Container(
                        height: 34,
                        width: 34,
                        decoration: BoxDecoration(
                          color: state.isPro
                              ? colors.brandSoft
                              : colors.surfaceSunken,
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Icon(
                          state.isPro
                              ? Icons.workspace_premium_outlined
                              : state.isSignedIn
                              ? Icons.verified_user_outlined
                              : Icons.person_outline_rounded,
                          size: 17,
                          color: state.isPro ? colors.brand : colors.muted,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: <Widget>[
                            Row(
                              children: <Widget>[
                                Flexible(
                                  child: Text(
                                    state.isPro
                                        ? state.planName
                                        : state.isSignedIn
                                        ? 'Free plan'
                                        : 'Guest access',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontFamily: AppTheme.bodyFamily,
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700,
                                      color: colors.ink,
                                    ),
                                  ),
                                ),
                                if (state.isPro) ...<Widget>[
                                  const SizedBox(width: 6),
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 6,
                                      vertical: 2,
                                    ),
                                    decoration: BoxDecoration(
                                      color: colors.brandSoft,
                                      borderRadius: BorderRadius.circular(5),
                                    ),
                                    child: Text(
                                      'ACTIVE',
                                      style: TextStyle(
                                        fontFamily: AppTheme.monoFamily,
                                        fontSize: 6.5,
                                        fontWeight: FontWeight.w700,
                                        letterSpacing: 0.6,
                                        color: colors.brand,
                                      ),
                                    ),
                                  ),
                                ],
                              ],
                            ),
                            const SizedBox(height: 2),
                            Text(
                              state.isPro
                                  ? 'All 14 markets · 20 slip selections · full record'
                                  : state.isSignedIn
                                  ? '3 slip selections · core markets · public record'
                                  : 'Sign in or create a free account to save picks, slips and alerts.',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontFamily: AppTheme.bodyFamily,
                                fontSize: 9.5,
                                height: 1.4,
                                color: colors.muted,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(width: 8),
                      if (!state.isSignedIn)
                        FilledButton(
                          onPressed: () => _openLogin(context),
                          style: FilledButton.styleFrom(
                            minimumSize: const Size(0, 34),
                            padding: const EdgeInsets.symmetric(horizontal: 12),
                            textStyle: const TextStyle(fontSize: 11),
                          ),
                          child: const Text('Sign in'),
                        )
                      else
                        OutlinedButton(
                          onPressed: () => _openPricing(context),
                          style: OutlinedButton.styleFrom(
                            minimumSize: const Size(0, 34),
                            padding: const EdgeInsets.symmetric(horizontal: 12),
                            textStyle: const TextStyle(fontSize: 11),
                          ),
                          child: Text(state.isPro ? 'Manage' : 'See plans'),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
        if (state.isSignedIn)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 24, 20, 0),
              child: _GroupLabel(label: 'Account settings'),
            ),
          ),
        if (state.isSignedIn)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
              child: AppCard(
                padding: const EdgeInsets.symmetric(
                  horizontal: 14,
                  vertical: 4,
                ),
                child: Column(
                  children: <Widget>[
                    _MenuRow(
                      icon: Icons.person_outline_rounded,
                      label: 'Edit profile',
                      hint: 'Name, email, username',
                      onTap: () => _openProfileEditor(context),
                    ),
                    Container(height: 1, color: colors.line),
                    _MenuRow(
                      icon: Icons.lock_outline_rounded,
                      label: 'Change password',
                      hint: 'Update your sign-in password',
                      onTap: () => _openPasswordEditor(context),
                    ),
                  ],
                ),
              ),
            ),
          ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 0),
            child: _GroupLabel(label: 'Data & sync'),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
              child: Row(
                children: <Widget>[
                  Icon(
                    state.dataMode == 'live'
                        ? Icons.cloud_done_outlined
                        : Icons.cloud_off_outlined,
                    size: 20,
                    color: state.dataMode == 'live'
                        ? colors.brand
                        : colors.amber,
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          state.dataMode == 'live'
                              ? 'Synced'
                              : state.dataMode == 'cached'
                              ? 'Offline snapshot'
                              : 'Demo data',
                          style: text.titleSmall,
                        ),
                        const SizedBox(height: 2),
                        Text(
                          state.lastSyncedAt == null
                              ? 'Not yet synchronized'
                              : 'Last synced ${Fmt.timeAgo(state.lastSyncedAt!)}',
                          style: text.bodySmall?.copyWith(
                            fontSize: 10.5,
                            color: colors.muted,
                          ),
                        ),
                      ],
                    ),
                  ),
                  TextButton(
                    onPressed: state.isRefreshing ? null : state.refresh,
                    child: Text(state.isRefreshing ? 'Syncing…' : 'Refresh'),
                  ),
                ],
              ),
            ),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 0),
            child: _GroupLabel(label: 'Appearance'),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.all(6),
              child: Row(
                children: <Widget>[
                  _ThemeOption(
                    icon: Icons.light_mode_outlined,
                    label: 'Light',
                    selected: state.themeMode == ThemeMode.light,
                    onTap: () => state.setThemeMode(ThemeMode.light),
                  ),
                  _ThemeOption(
                    icon: Icons.dark_mode_outlined,
                    label: 'Dark',
                    selected: state.themeMode == ThemeMode.dark,
                    onTap: () => state.setThemeMode(ThemeMode.dark),
                  ),
                  _ThemeOption(
                    icon: Icons.brightness_auto_outlined,
                    label: 'System',
                    selected: state.themeMode == ThemeMode.system,
                    onTap: () => state.setThemeMode(ThemeMode.system),
                  ),
                ],
              ),
            ),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 0),
            child: _GroupLabel(label: 'Preferences'),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              child: Column(
                children: <Widget>[
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 9),
                    child: Row(
                      children: <Widget>[
                        _MenuIcon(icon: Icons.notifications_none_rounded),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              Text(
                                'Notifications',
                                style: text.titleSmall?.copyWith(fontSize: 13),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                'Recommended picks and settlements',
                                style: text.bodySmall?.copyWith(
                                  fontSize: 10.5,
                                  color: colors.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        Switch(
                          value: state.notificationsEnabled,
                          onChanged: state.setNotificationsEnabled,
                          activeThumbColor: Colors.white,
                          activeTrackColor: colors.brand,
                          inactiveTrackColor: colors.surfaceSunken,
                          inactiveThumbColor: colors.faint,
                        ),
                      ],
                    ),
                  ),
                  Container(height: 1, color: colors.line),
                  _MenuRow(
                    icon: Icons.schedule_rounded,
                    label: 'Kick-off time zone',
                    hint: 'Africa/Lagos',
                    onTap: () => _showInfoSheet(
                      context,
                      title: 'Time zone',
                      body:
                          'Kick-off times are displayed in this device’s time '
                          'zone after conversion from the API timestamp.',
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 0),
            child: _GroupLabel(label: 'Support & safety'),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
            child: AppCard(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              child: Column(
                children: <Widget>[
                  _MenuRow(
                    icon: Icons.health_and_safety_outlined,
                    label: 'Responsible play',
                    hint: 'Deposit limits, breaks',
                    onTap: () => _showInfoSheet(
                      context,
                      title: 'Responsible play',
                      body:
                          'Betly is an analytics product, not a bookmaker. Set a '
                          'budget before you bet, never chase losses, and take a '
                          'break when it stops being fun. Support is available '
                          'through BeGambleAware and local services. 18+.',
                    ),
                  ),
                  Container(height: 1, color: colors.line),
                  _MenuRow(
                    icon: Icons.science_outlined,
                    label: 'Methodology',
                    hint: 'How the model works',
                    onTap: () => _showInfoSheet(
                      context,
                      title: 'Methodology',
                      body:
                          'The engine blends a Dixon–Coles adjusted bivariate '
                          'Poisson goal model with gradient-boosted regressors. '
                          'Machine learning is used only when it improves '
                          'validation log loss and MAE over the statistical '
                          'baseline. Probabilities are published before kick-off '
                          'and never rewritten after settlement.',
                    ),
                  ),
                  Container(height: 1, color: colors.line),
                  _MenuRow(
                    icon: Icons.privacy_tip_outlined,
                    label: 'Privacy & data',
                    hint: 'Your data stays yours',
                    onTap: () => _showInfoSheet(
                      context,
                      title: 'Privacy & data',
                      body: state.dataMode == 'live'
                          ? 'Saved predictions, notification state and preferences '
                                'sync to your Betly account. Your password is never stored.'
                          : 'Saved predictions, slips and preferences are kept locally '
                                'while Betly is in demo or offline mode. Your password '
                                'is never stored.',
                    ),
                  ),
                  Container(height: 1, color: colors.line),
                  _MenuRow(
                    icon: Icons.support_agent_rounded,
                    label: 'Contact support',
                    hint: 'We reply within a day',
                    onTap: () => _showInfoSheet(
                      context,
                      title: 'Support',
                      body:
                          'Reach the Betly team at support@betly.app. Include '
                          'your account email and, for settlement questions, the '
                          'fixture and market name.',
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        if (state.isSignedIn)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
              child: SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: () => _confirmSignOut(context, state),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: colors.rose,
                    side: BorderSide(
                      color: colors.rose.withValues(alpha: 0.35),
                    ),
                  ),
                  icon: const Icon(Icons.logout_rounded, size: 16),
                  label: const Text('Sign out'),
                ),
              ),
            ),
          ),
        if (state.isSignedIn)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
              child: TextButton.icon(
                onPressed: () => _confirmDeleteAccount(context, state),
                style: TextButton.styleFrom(foregroundColor: colors.rose),
                icon: const Icon(Icons.person_off_outlined, size: 17),
                label: const Text('Deactivate account'),
              ),
            ),
          ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 30, 20, 104),
            child: Column(
              children: <Widget>[
                const BrandLockup(size: 30, showTagline: true),
                const SizedBox(height: 12),
                Text(
                  'Version 1.0.0 · Android & iOS',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    letterSpacing: 0.4,
                    color: colors.faint,
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  'Football intelligence, not guesswork.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 11,
                    fontStyle: FontStyle.italic,
                    color: colors.muted,
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Future<void> _openPricing(BuildContext context) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const PricingScreen()),
    );
  }

  void _openLogin(BuildContext context) {
    Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => const LoginScreen()));
  }

  void _openProfileEditor(BuildContext context) {
    Navigator.of(
      context,
    ).push(MaterialPageRoute<void>(builder: (_) => const EditProfileScreen()));
  }

  void _openPasswordEditor(BuildContext context) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const ChangePasswordScreen()),
    );
  }

  void _confirmDeleteAccount(BuildContext context, AppState state) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const DeleteAccountScreen()),
    );
  }

  Future<void> _confirmSignOut(BuildContext context, AppState state) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: const Text('Sign out?'),
          content: const Text(
            'Your saved predictions stay on this device. You can sign back in '
            'at any time.',
          ),
          actions: <Widget>[
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: const Text('Stay'),
            ),
            FilledButton(
              onPressed: () => Navigator.of(context).pop(true),
              child: const Text('Sign out'),
            ),
          ],
        );
      },
    );
    if (confirmed ?? false) {
      await state.signOut();
    }
  }

  Future<void> _showInfoSheet(
    BuildContext context, {
    required String title,
    required String body,
  }) async {
    final colors = context.colors;
    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) {
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(title, style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(height: 10),
                Text(
                  body,
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 12.5,
                    height: 1.6,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: () => Navigator.of(context).pop(),
                    child: const Text('Close'),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _GroupLabel extends StatelessWidget {
  const _GroupLabel({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: <Widget>[
        Text(
          label.toUpperCase(),
          style: TextStyle(
            fontFamily: AppTheme.monoFamily,
            fontSize: 9,
            fontWeight: FontWeight.w600,
            letterSpacing: 1.1,
            color: context.colors.muted,
          ),
        ),
        const SizedBox(width: 10),
        Expanded(child: Container(height: 1, color: context.colors.line)),
      ],
    );
  }
}

class _ThemeOption extends StatelessWidget {
  const _ThemeOption({
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Expanded(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(11),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 200),
          padding: const EdgeInsets.symmetric(vertical: 11),
          decoration: BoxDecoration(
            color: selected ? colors.brandSoft : Colors.transparent,
            borderRadius: BorderRadius.circular(11),
            border: Border.all(
              color: selected
                  ? colors.brand.withValues(alpha: 0.28)
                  : Colors.transparent,
            ),
          ),
          child: Column(
            children: <Widget>[
              Icon(
                icon,
                size: 18,
                color: selected ? colors.brand : colors.muted,
              ),
              const SizedBox(height: 5),
              Text(
                label,
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 11,
                  fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                  color: selected ? colors.brand : colors.muted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _MenuIcon extends StatelessWidget {
  const _MenuIcon({required this.icon});

  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Container(
      height: 34,
      width: 34,
      decoration: BoxDecoration(
        color: colors.surfaceMuted,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: colors.line),
      ),
      child: Icon(icon, size: 16, color: colors.muted),
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.label,
    required this.hint,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final String hint;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 9),
        child: Row(
          children: <Widget>[
            _MenuIcon(icon: icon),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(label, style: text.titleSmall?.copyWith(fontSize: 13)),
                  const SizedBox(height: 2),
                  Text(
                    hint,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: text.bodySmall?.copyWith(
                      fontSize: 10.5,
                      color: colors.muted,
                    ),
                  ),
                ],
              ),
            ),
            Icon(Icons.chevron_right_rounded, size: 17, color: colors.faint),
          ],
        ),
      ),
    );
  }
}
