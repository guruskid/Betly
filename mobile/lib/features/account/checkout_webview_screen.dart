import 'package:material_ui/material_ui.dart';
import 'package:webview_flutter/webview_flutter.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models.dart';

enum CheckoutOutcome { completed, cancelled, closed }

/// Hosts the payment gateway page inside the app. The customer never needs
/// to know which gateway the backend selected.
class CheckoutWebViewScreen extends StatefulWidget {
  const CheckoutWebViewScreen({super.key, required this.session});

  final CheckoutSession session;

  @override
  State<CheckoutWebViewScreen> createState() => _CheckoutWebViewScreenState();
}

class _CheckoutWebViewScreenState extends State<CheckoutWebViewScreen> {
  late final WebViewController _controller;
  bool _loading = true;
  String? _error;
  bool _finished = false;

  @override
  void initState() {
    super.initState();
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(const Color(0xFFFFFFFF))
      ..setNavigationDelegate(
        NavigationDelegate(
          onNavigationRequest: (request) {
            final outcome = _outcomeFor(request.url);
            if (outcome != null) {
              _finish(outcome);
              return NavigationDecision.prevent;
            }
            return NavigationDecision.navigate;
          },
          onPageStarted: (_) {
            if (!mounted) {
              return;
            }
            setState(() {
              _loading = true;
              _error = null;
            });
          },
          onPageFinished: (_) {
            if (!mounted) {
              return;
            }
            setState(() => _loading = false);
          },
          onWebResourceError: (error) {
            if (!mounted || error.isForMainFrame == false) {
              return;
            }
            setState(() {
              _loading = false;
              _error = error.description;
            });
          },
        ),
      )
      ..loadRequest(Uri.parse(widget.session.authorizationUrl));
  }

  CheckoutOutcome? _outcomeFor(String value) {
    final uri = Uri.tryParse(value);
    if (uri == null) {
      return null;
    }
    final success = Uri.tryParse(widget.session.successUrl);
    final cancel = Uri.tryParse(widget.session.cancelUrl);

    if (success != null && _matches(uri, success)) {
      return CheckoutOutcome.completed;
    }
    if (cancel != null && _matches(uri, cancel)) {
      return CheckoutOutcome.cancelled;
    }
    return null;
  }

  bool _matches(Uri value, Uri target) {
    if (target.path.isEmpty) {
      return false;
    }
    return value.path == target.path &&
        (target.host.isEmpty || value.host == target.host);
  }

  void _finish(CheckoutOutcome outcome) {
    if (_finished || !mounted) {
      return;
    }
    _finished = true;
    Navigator.of(context).pop(outcome);
  }

  Future<bool> _onWillPop() async {
    _finish(CheckoutOutcome.closed);
    return false;
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _finish(CheckoutOutcome.closed);
        }
      },
      child: Scaffold(
        backgroundColor: Colors.white,
        appBar: AppBar(
          backgroundColor: colors.surface,
          elevation: 0,
          leading: IconButton(
            tooltip: 'Close checkout',
            onPressed: _onWillPop,
            icon: Icon(Icons.close_rounded, color: colors.ink),
          ),
          title: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Text(
                'Secure checkout',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: colors.ink,
                ),
              ),
              Text(
                '${widget.session.planName} · ${widget.session.currency} '
                '${widget.session.amount.toStringAsFixed(0)}',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 9.5,
                  color: colors.muted,
                ),
              ),
            ],
          ),
          actions: <Widget>[
            IconButton(
              tooltip: 'Reload checkout',
              onPressed: () => _controller.reload(),
              icon: Icon(Icons.refresh_rounded, color: colors.muted, size: 19),
            ),
          ],
        ),
        body: Stack(
          children: <Widget>[
            WebViewWidget(controller: _controller),
            if (_loading)
              const Positioned(
                top: 0,
                left: 0,
                right: 0,
                child: LinearProgressIndicator(minHeight: 2),
              ),
            if (_error != null)
              Positioned.fill(
                child: ColoredBox(
                  color: Colors.white,
                  child: Center(
                    child: Padding(
                      padding: const EdgeInsets.all(28),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: <Widget>[
                          Icon(
                            Icons.cloud_off_outlined,
                            size: 28,
                            color: colors.rose,
                          ),
                          const SizedBox(height: 10),
                          Text(
                            'The payment page could not load.',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: colors.ink,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 10.5,
                              height: 1.45,
                              color: colors.muted,
                            ),
                          ),
                          const SizedBox(height: 14),
                          FilledButton(
                            onPressed: () => _controller.reload(),
                            child: const Text('Try again'),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
