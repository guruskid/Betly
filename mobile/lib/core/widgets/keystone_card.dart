import 'package:material_ui/material_ui.dart';

import '../../data/models.dart';
import '../../state/app_state.dart';
import '../theme/app_colors.dart';
import '../theme/app_theme.dart';
import '../utils/formatters.dart';
import 'app_card.dart';

/// The day's Keystone board: the goal markets the model trusts most, shown
/// as an honest 1, 3 or 5-leg ticket. The combined figure is the product of
/// the legs, never a promise.
class KeystoneCard extends StatefulWidget {
  const KeystoneCard({
    super.key,
    required this.board,
    this.onOpenFixture,
    this.onAdd,
    this.isInSlip,
    this.onLocked,
  });

  final KeystoneBoard board;
  final void Function(String fixtureId)? onOpenFixture;

  /// Adds a leg to the slip by prediction id.
  final void Function(String predictionId)? onAdd;

  /// Whether a leg's prediction is already in the slip.
  final bool Function(String predictionId)? isInSlip;
  final VoidCallback? onLocked;

  @override
  State<KeystoneCard> createState() => _KeystoneCardState();
}

class _KeystoneCardState extends State<KeystoneCard> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final offline = AppScope.of(context).connectionLost;
    final board = widget.board;
    final tickets = board.tickets
        .where((ticket) => ticket.legs.isNotEmpty)
        .toList();

    if (tickets.isEmpty) {
      return const SizedBox.shrink();
    }

    final selected = tickets[_index.clamp(0, tickets.length - 1)];
    final locked = board.isLocked;

    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 13, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Container(
                height: 24,
                width: 24,
                decoration: BoxDecoration(
                  color: colors.brand,
                  borderRadius: BorderRadius.circular(7),
                ),
                child: Icon(
                  Icons.diamond_outlined,
                  size: 13,
                  color: colors.onBrand,
                ),
              ),
              const SizedBox(width: 8),
              Text(
                'KEYSTONE',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 10,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.1,
                  color: colors.ink,
                ),
              ),
              const Spacer(),
              if (board.hitRate != null)
                Text(
                  '${board.hitRate!.toStringAsFixed(1)}% · '
                  '${Fmt.count(board.settled ?? 0)} settled',
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 8.5,
                    fontWeight: FontWeight.w600,
                    color: colors.muted,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            'The goal calls the model trusts most in today’s fixtures, screened for a 0–0.',
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10.5,
              height: 1.35,
              color: colors.muted,
            ),
          ),
          const SizedBox(height: 11),
          Row(
            children: <Widget>[
              for (final entry in tickets.asMap().entries) ...<Widget>[
                if (entry.key > 0) const SizedBox(width: 7),
                Expanded(
                  child: _TicketChip(
                    label: entry.value.size == 1
                        ? 'Single'
                        : '${entry.value.size} legs',
                    value: entry.value.combinedProbability != null
                        ? '${entry.value.combinedProbability!.toStringAsFixed(1)}%'
                        : (entry.value.locked ? 'Pro' : '—'),
                    selected: entry.value.key == selected.key,
                    onTap: () => setState(() => _index = entry.key),
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 11),
          for (final leg in selected.legs) ...<Widget>[
            _LegRow(
              leg: leg,
              inSlip: widget.isInSlip?.call(leg.predictionId) ?? false,
              addLocked: offline,
              onAdd: widget.onAdd == null || leg.predictionId.isEmpty
                  ? null
                  : () => widget.onAdd?.call(leg.predictionId),
              onTap: locked
                  ? widget.onLocked
                  : (leg.fixtureId.isEmpty
                        ? null
                        : () => widget.onOpenFixture?.call(leg.fixtureId)),
            ),
            if (leg != selected.legs.last)
              Divider(height: 14, color: colors.line, thickness: 0.8),
          ],
          if (locked) ...<Widget>[
            const SizedBox(height: 10),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: widget.onLocked,
                icon: const Icon(Icons.lock_outline_rounded, size: 15),
                label: Text(
                  'Unlock the ${selected.size == 1 ? 'pick' : '${selected.size} legs'} with Pro',
                ),
              ),
            ),
          ],
          const SizedBox(height: 8),
          Text(
            board.disclaimer,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 9,
              color: colors.faint,
            ),
          ),
        ],
      ),
    );
  }
}

class _TicketChip extends StatelessWidget {
  const _TicketChip({
    required this.label,
    required this.value,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final String value;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Material(
      color: selected ? colors.brand : colors.surfaceMuted,
      borderRadius: BorderRadius.circular(9),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(9),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 7),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                label.toUpperCase(),
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 7.5,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 0.6,
                  color: selected
                      ? colors.onBrand.withValues(alpha: 0.72)
                      : colors.faint,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                value,
                style: TextStyle(
                  fontFamily: AppTheme.displayFamily,
                  fontSize: 14,
                  height: 1,
                  fontWeight: FontWeight.w700,
                  color: selected ? colors.onBrand : colors.ink,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _LegRow extends StatelessWidget {
  const _LegRow({
    required this.leg,
    this.onTap,
    this.onAdd,
    this.inSlip = false,
    this.addLocked = false,
  });

  final KeystoneLeg leg;
  final VoidCallback? onTap;
  final VoidCallback? onAdd;
  final bool inSlip;
  final bool addLocked;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Row(
          children: <Widget>[
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    leg.fixtureLabel,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: colors.ink,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    leg.locked
                        ? '${leg.marketName} · Pro'
                        : '${leg.marketName} · ${leg.outcomeLabel ?? '—'}'
                              '${leg.bookmakers.isEmpty ? '' : ' · ${leg.bookmakers.length}/${leg.bookmakersChecked} books'}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 9.5,
                      color: colors.muted,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            if (leg.locked)
              Icon(Icons.lock_outline_rounded, size: 15, color: colors.faint)
            else ...<Widget>[
              Text(
                '${leg.probability?.toStringAsFixed(1) ?? '—'}%',
                style: TextStyle(
                  fontFamily: AppTheme.displayFamily,
                  fontSize: 15,
                  fontWeight: FontWeight.w700,
                  color: colors.brand,
                ),
              ),
              if (inSlip) ...<Widget>[
                const SizedBox(width: 6),
                Icon(Icons.check_circle_rounded, size: 15, color: colors.brand),
                const SizedBox(width: 3),
                Text(
                  'Added',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9,
                    fontWeight: FontWeight.w700,
                    color: colors.brand,
                  ),
                ),
              ] else if (onAdd != null || addLocked) ...<Widget>[
                const SizedBox(width: 8),
                _AddChip(onTap: addLocked ? null : onAdd, locked: addLocked),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

class _AddChip extends StatelessWidget {
  const _AddChip({this.onTap, this.locked = false});

  final VoidCallback? onTap;
  final bool locked;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return Semantics(
      button: !locked,
      enabled: !locked && onTap != null,
      label: locked ? 'Add is locked while offline' : 'Add to slip',
      child: Material(
        color: locked ? colors.surfaceMuted : colors.brandSoft,
        borderRadius: BorderRadius.circular(7),
        child: InkWell(
          onTap: locked ? null : onTap,
          borderRadius: BorderRadius.circular(7),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(7),
              border: Border.all(
                color: locked
                    ? colors.line
                    : colors.brand.withValues(alpha: 0.25),
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                Icon(
                  locked ? Icons.lock_outline_rounded : Icons.add_rounded,
                  size: 11,
                  color: locked ? colors.faint : colors.brand,
                ),
                const SizedBox(width: 2),
                Text(
                  'Add',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 9.5,
                    height: 1.1,
                    fontWeight: FontWeight.w700,
                    color: locked ? colors.faint : colors.brand,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
