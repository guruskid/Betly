import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/brand_mark.dart';
import '../../core/widgets/screen_header.dart';
import '../../data/app_exception.dart';
import '../../state/app_state.dart';
import 'register_screen.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  bool _obscure = true;
  bool _remember = true;
  bool _loading = false;
  String? _error;
  String? _challengeId;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  void _quickLogin(String email, String password) {
    _email.text = email;
    _password.text = password;
    _submit();
  }

  Future<void> _openRegister() async {
    final registered = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(builder: (_) => const RegisterScreen()),
    );
    if (registered == true && mounted) {
      Navigator.of(context).pop();
    }
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final state = AppScope.read(context);
      final result = _challengeId == null
          ? await state.login(
              _email.text.trim(),
              _password.text,
              remember: _remember,
            )
          : await state.verifyTwoFactor(_challengeId!, _code.text.trim());
      if (!mounted) {
        return;
      }
      if (result.twoFactorRequired) {
        setState(() {
          _challengeId = result.challengeId;
          _loading = false;
        });
        return;
      }
      Navigator.of(context).pop();
    } on AppException catch (error) {
      if (mounted) {
        setState(() {
          _error = error.message;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = 'Sign-in failed. Please try again.';
          _loading = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    final text = Theme.of(context).textTheme;

    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(22, 10, 22, 26),
          children: <Widget>[
            Row(
              children: <Widget>[
                HeaderIconButton(
                  icon: Icons.arrow_back_rounded,
                  onTap: () => Navigator.of(context).pop(),
                ),
                const Spacer(),
                const BrandLockup(size: 30),
              ],
            ),
            const SizedBox(height: 36),
            Text(
              'Welcome\nback.',
              style: text.displayMedium?.copyWith(
                fontSize: 38,
                height: 1.02,
                letterSpacing: -1.4,
              ),
            ),
            const SizedBox(height: 10),
            Text(
              'Sign in to sync saved picks, slips and your personal record.',
              style: text.bodyMedium?.copyWith(
                fontSize: 13,
                height: 1.55,
                color: colors.muted,
              ),
            ),
            const SizedBox(height: 30),
            Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    _challengeId == null ? 'EMAIL' : 'AUTHENTICATOR CODE',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 8.5,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 1,
                      color: colors.muted,
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _challengeId == null ? _email : _code,
                    keyboardType: TextInputType.emailAddress,
                    textInputAction: _challengeId == null
                        ? TextInputAction.next
                        : TextInputAction.done,
                    autocorrect: false,
                    decoration: InputDecoration(
                      hintText: _challengeId == null
                          ? 'you@example.com'
                          : '6-digit code',
                      prefixIcon: Icon(
                        _challengeId == null
                            ? Icons.alternate_email_rounded
                            : Icons.security_rounded,
                        size: 18,
                      ),
                    ),
                    validator: (value) {
                      final text = value?.trim() ?? '';
                      if (_challengeId != null && text.length < 6) {
                        return 'Enter the authentication code';
                      }
                      if (_challengeId == null &&
                          (text.isEmpty || !text.contains('@'))) {
                        return 'Enter a valid email address';
                      }
                      return null;
                    },
                  ),
                  if (_challengeId == null) ...<Widget>[
                    const SizedBox(height: 18),
                    Row(
                      children: <Widget>[
                        Text(
                          'PASSWORD',
                          style: TextStyle(
                            fontFamily: AppTheme.monoFamily,
                            fontSize: 8.5,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 1,
                            color: colors.muted,
                          ),
                        ),
                        const Spacer(),
                        GestureDetector(
                          onTap: () => _showResetSheet(context),
                          child: Text(
                            'Forgot?',
                            style: TextStyle(
                              fontFamily: AppTheme.bodyFamily,
                              fontSize: 11,
                              fontWeight: FontWeight.w600,
                              color: colors.brand,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    TextFormField(
                      controller: _password,
                      obscureText: _obscure,
                      textInputAction: TextInputAction.done,
                      onFieldSubmitted: (_) => _submit(),
                      decoration: InputDecoration(
                        hintText: 'Your password',
                        prefixIcon: const Icon(
                          Icons.lock_outline_rounded,
                          size: 18,
                        ),
                        suffixIcon: IconButton(
                          onPressed: () => setState(() => _obscure = !_obscure),
                          icon: Icon(
                            _obscure
                                ? Icons.visibility_outlined
                                : Icons.visibility_off_outlined,
                            size: 18,
                          ),
                        ),
                      ),
                      validator: (value) => (value?.length ?? 0) < 8
                          ? 'At least 8 characters'
                          : null,
                    ),
                  ],
                  if (_error != null) ...<Widget>[
                    const SizedBox(height: 12),
                    Text(
                      _error!,
                      style: TextStyle(color: colors.rose, fontSize: 11.5),
                    ),
                  ],
                  const SizedBox(height: 14),
                  if (_challengeId == null)
                    Row(
                      children: <Widget>[
                        Checkbox(
                          value: _remember,
                          onChanged: (value) =>
                              setState(() => _remember = value ?? true),
                          activeColor: colors.brand,
                          side: BorderSide(
                            color: colors.lineStrong,
                            width: 1.4,
                          ),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(5),
                          ),
                          materialTapTargetSize:
                              MaterialTapTargetSize.shrinkWrap,
                          visualDensity: VisualDensity.compact,
                        ),
                        const SizedBox(width: 1),
                        Text(
                          'Keep me signed in',
                          style: TextStyle(
                            fontFamily: AppTheme.bodyFamily,
                            fontSize: 12,
                            color: colors.muted,
                          ),
                        ),
                      ],
                    ),
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton(
                      onPressed: _loading ? null : _submit,
                      child: _loading
                          ? const SizedBox(
                              height: 18,
                              width: 18,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : Text(
                              _challengeId == null ? 'Sign in' : 'Verify code',
                            ),
                    ),
                  ),
                  if (_challengeId != null)
                    Center(
                      child: TextButton(
                        onPressed: _loading
                            ? null
                            : () => setState(() {
                                _challengeId = null;
                                _code.clear();
                              }),
                        child: const Text('Use another account'),
                      ),
                    ),
                  const SizedBox(height: 14),
                  Text(
                    'DEMO ACCOUNTS',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 8,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 1,
                      color: colors.faint,
                    ),
                  ),
                  const SizedBox(height: 7),
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: OutlinedButton(
                          onPressed: _loading
                              ? null
                              : () => _quickLogin(
                                  'free@betly.test',
                                  'Free@12345',
                                ),
                          child: const Text('Free demo'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton(
                          onPressed: _loading
                              ? null
                              : () => _quickLogin(
                                  'demo@betly.test',
                                  'Demo@12345',
                                ),
                          child: const Text('Pro demo'),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 18),
            Row(
              children: <Widget>[
                Expanded(child: Container(height: 1, color: colors.line)),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 10),
                  child: Text(
                    'OR',
                    style: TextStyle(
                      fontFamily: AppTheme.monoFamily,
                      fontSize: 8,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 1,
                      color: colors.faint,
                    ),
                  ),
                ),
                Expanded(child: Container(height: 1, color: colors.line)),
              ],
            ),
            const SizedBox(height: 18),
            const InfoBanner(
              icon: Icons.info_outline_rounded,
              message:
                  'Live sign-in connects to the configured Betly API. Passwords '
                  'are never saved on this device.',
            ),
            const SizedBox(height: 26),
            Center(
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[
                  Text(
                    'New to Betly?',
                    style: TextStyle(
                      fontFamily: AppTheme.bodyFamily,
                      fontSize: 12,
                      color: colors.muted,
                    ),
                  ),
                  const SizedBox(width: 4),
                  GestureDetector(
                    onTap: _openRegister,
                    child: Text(
                      'Create an account',
                      style: TextStyle(
                        fontFamily: AppTheme.bodyFamily,
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: colors.brand,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),
            Center(
              child: Text(
                'PROBABILITIES, NOT GUARANTEES · 18+',
                style: TextStyle(
                  fontFamily: AppTheme.monoFamily,
                  fontSize: 8,
                  fontWeight: FontWeight.w600,
                  letterSpacing: 1,
                  color: colors.faint,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _showResetSheet(BuildContext context) async {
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
                Text(
                  'Web account',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 8),
                Text(
                  'Registration and password reset are handled by the Betly web '
                  'account. Mobile sign-in uses the same email and password '
                  'and supports two-factor authentication.',
                  style: TextStyle(
                    fontFamily: AppTheme.bodyFamily,
                    fontSize: 12.5,
                    height: 1.55,
                    color: colors.muted,
                  ),
                ),
                const SizedBox(height: 16),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: () => Navigator.of(context).pop(),
                    child: const Text('Got it'),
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
