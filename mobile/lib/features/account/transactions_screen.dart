import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/screen_header.dart';
import '../../data/app_exception.dart';
import '../../data/models.dart';
import '../../state/app_state.dart';
import 'pricing_screen.dart';

class TransactionsScreen extends StatefulWidget {
  const TransactionsScreen({super.key});

  @override
  State<TransactionsScreen> createState() => _TransactionsScreenState();
}

class _TransactionsScreenState extends State<TransactionsScreen> {
  List<PaymentTransaction> _transactions = const <PaymentTransaction>[];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final transactions = await AppScope.read(context).fetchTransactions();
      if (!mounted) {
        return;
      }
      setState(() {
        _transactions = transactions;
        _loading = false;
      });
    } on AppException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = error.message;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _error = 'Payments could not be loaded. Please try again.';
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          color: colors.brand,
          onRefresh: _load,
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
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
                  eyebrow: 'Billing',
                  title: 'Payments',
                  subtitle:
                      'Every checkout, its plan and the amount you paid.',
                  padding: EdgeInsets.fromLTRB(20, 18, 20, 0),
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 20, 20, 0),
                  child: _SummaryCard(
                    transactions: _transactions,
                    loading: _loading,
                  ),
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 22, 20, 0),
                  child: Text(
                    'TRANSACTIONS',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 9,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 1.1,
                      color: colors.muted,
                    ),
                  ),
                ),
              ),
              if (_loading)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 60),
                    child: Center(
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: colors.brand,
                      ),
                    ),
                  ),
                )
              else if (_error != null)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                    child: AppCard(
                      child: Column(
                        children: <Widget>[
                          Icon(
                            Icons.cloud_off_outlined,
                            size: 22,
                            color: colors.muted,
                          ),
                          const SizedBox(height: 10),
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 12,
                              color: colors.muted,
                            ),
                          ),
                          const SizedBox(height: 12),
                          OutlinedButton.icon(
                            onPressed: _load,
                            icon: const Icon(Icons.refresh_rounded, size: 16),
                            label: const Text('Try again'),
                          ),
                        ],
                      ),
                    ),
                  ),
                )
              else if (_transactions.isEmpty)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                    child: AppCard(
                      child: Column(
                        children: <Widget>[
                          Icon(
                            Icons.receipt_long_outlined,
                            size: 26,
                            color: colors.muted,
                          ),
                          const SizedBox(height: 10),
                          Text(
                            'No payments yet',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                              color: colors.ink,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'When you upgrade to Pro, every checkout and receipt '
                            'appears here on this device and on the web.',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 11,
                              height: 1.5,
                              color: colors.muted,
                            ),
                          ),
                          const SizedBox(height: 14),
                          FilledButton(
                            onPressed: () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const PricingScreen(),
                              ),
                            ),
                            child: const Text('See plans'),
                          ),
                        ],
                      ),
                    ),
                  ),
                )
              else
                SliverList.separated(
                  itemCount: _transactions.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (context, index) => Padding(
                    padding: EdgeInsets.fromLTRB(
                      20,
                      index == 0 ? 10 : 0,
                      20,
                      0,
                    ),
                    child: _TransactionCard(transaction: _transactions[index]),
                  ),
                ),
              const SliverToBoxAdapter(child: SizedBox(height: 104)),
            ],
          ),
        ),
      ),
    );
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.transactions, required this.loading});

  final List<PaymentTransaction> transactions;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final paid = transactions.where((item) => item.isPaid).toList();
    final total = paid.fold<double>(0, (carry, item) => carry + item.amount);
    final currency = paid.isNotEmpty ? paid.first.currency : 'NGN';
    final labelled = '${paid.length} confirmed payment'
        '${paid.length == 1 ? '' : 's'}';
    final parts = total.toStringAsFixed(2).split('.');
    final whole = parts.first;
    final buffer = StringBuffer();
    for (var index = 0; index < whole.length; index++) {
      if (index > 0 && (whole.length - index) % 3 == 0) {
        buffer.write(',');
      }
      buffer.write(whole[index]);
    }

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: <Color>[colors.brandDeep, colors.brand],
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            'TOTAL PAID',
            style: TextStyle(
              fontFamily: AppTheme.monoFamily,
              fontSize: 8.5,
              fontWeight: FontWeight.w600,
              letterSpacing: 1.2,
              color: colors.onBrand.withValues(alpha: 0.65),
            ),
          ),
          const SizedBox(height: 8),
          Text(
            loading ? '—' : '$currency $buffer.${parts.last}',
            style: TextStyle(
              fontFamily: AppTheme.displayFamily,
              fontSize: 28,
              fontWeight: FontWeight.w700,
              letterSpacing: -0.8,
              color: colors.onBrand,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            loading ? 'Loading your receipts…' : labelled,
            style: TextStyle(
              fontFamily: AppTheme.bodyFamily,
              fontSize: 10.5,
              color: colors.onBrand.withValues(alpha: 0.75),
            ),
          ),
        ],
      ),
    );
  }
}

class _TransactionCard extends StatelessWidget {
  const _TransactionCard({required this.transaction});

  final PaymentTransaction transaction;

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;
    final statusColor = switch (transaction.status) {
      'completed' => colors.brand,
      'pending' => colors.amber,
      'failed' => colors.rose,
      'refunded' => colors.sky,
      _ => colors.muted,
    };
    final statusSoft = switch (transaction.status) {
      'completed' => colors.brandSoft,
      'pending' => colors.amberSoft,
      'failed' => colors.roseSoft,
      'refunded' => colors.skySoft,
      _ => colors.surfaceSunken,
    };
    final date = transaction.completedAt ?? transaction.createdAt;

    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Container(
                height: 36,
                width: 36,
                decoration: BoxDecoration(
                  color: statusSoft,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(
                  transaction.isPaid
                      ? Icons.check_rounded
                      : Icons.schedule_rounded,
                  size: 18,
                  color: statusColor,
                ),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      transaction.plan,
                      style: text.titleSmall?.copyWith(fontSize: 13),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      date == null
                          ? 'Date unavailable'
                          : '${Fmt.shortDate(date)} · ${Fmt.clock(date)}',
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 10,
                        color: colors.muted,
                      ),
                    ),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: <Widget>[
                  Text(
                    transaction.amountLabel,
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: colors.ink,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 7,
                      vertical: 2,
                    ),
                    decoration: BoxDecoration(
                      color: statusSoft,
                      borderRadius: BorderRadius.circular(5),
                    ),
                    child: Text(
                      transaction.statusLabel.toUpperCase(),
                      style: TextStyle(
                        fontFamily: AppTheme.monoFamily,
                        fontSize: 7,
                        fontWeight: FontWeight.w700,
                        letterSpacing: 0.6,
                        color: statusColor,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 10),
          Container(height: 1, color: colors.line),
          const SizedBox(height: 8),
          Row(
            children: <Widget>[
              Expanded(
                child: Text(
                  transaction.reference,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontFamily: AppTheme.monoFamily,
                    fontSize: 9,
                    color: colors.faint,
                  ),
                ),
              ),
              Text(
                _gatewayLabel(transaction.gateway),
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 9.5,
                  fontWeight: FontWeight.w600,
                  color: colors.muted,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  static String _gatewayLabel(String gateway) => switch (gateway) {
    'paystack' => 'Paystack',
    'bachs' => 'Bachs',
    _ => gateway.isEmpty ? 'Card' : gateway[0].toUpperCase() + gateway.substring(1),
  };
}
