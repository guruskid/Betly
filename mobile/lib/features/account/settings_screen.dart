import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/screen_header.dart';
import '../../state/app_state.dart';

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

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
                eyebrow: 'Settings',
                title: 'Your app',
                subtitle: 'Appearance and alerts for this device.',
                padding: EdgeInsets.fromLTRB(20, 18, 20, 0),
              ),
            ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 22, 20, 0),
                child: _SettingsLabel(label: 'Appearance'),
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
                child: _SettingsLabel(label: 'Preferences'),
              ),
            ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
                child: AppCard(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 14,
                    vertical: 4,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 9),
                    child: Row(
                      children: <Widget>[
                        _SettingsIcon(icon: Icons.notifications_none_rounded),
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
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
                child: Text(
                  'These settings apply only to this device.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 10,
                    height: 1.5,
                    color: colors.muted,
                  ),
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

class _SettingsLabel extends StatelessWidget {
  const _SettingsLabel({required this.label});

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

class _SettingsIcon extends StatelessWidget {
  const _SettingsIcon({required this.icon});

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
