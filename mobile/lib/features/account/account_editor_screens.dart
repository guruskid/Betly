import 'package:material_ui/material_ui.dart';

import '../../core/theme/app_colors.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/screen_header.dart';
import '../../data/app_exception.dart';
import '../../state/app_state.dart';

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _username;
  late final TextEditingController _email;
  late final TextEditingController _timezone;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    final state = AppScope.read(context);
    _name = TextEditingController(text: state.userName ?? '');
    _username = TextEditingController(text: state.username);
    _email = TextEditingController(text: state.userEmail ?? '');
    _timezone = TextEditingController(text: state.timezone);
  }

  @override
  void dispose() {
    _name.dispose();
    _username.dispose();
    _email.dispose();
    _timezone.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }
    setState(() => _saving = true);
    try {
      await AppScope.read(context).updateProfile(
        name: _name.text.trim(),
        email: _email.text.trim(),
        username: _username.text.trim(),
        timezone: _timezone.text.trim(),
      );
      if (!mounted) return;
      Navigator.of(context).pop();
      ScaffoldMessenger.of(context)
          .showSnackBar(const SnackBar(content: Text('Profile updated.')));
    } on AppException catch (error) {
      if (mounted) _showError(error.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    return _AccountEditorScaffold(
      eyebrow: 'Profile',
      title: 'Edit profile',
      child: Form(
        key: _formKey,
        child: Column(
          children: <Widget>[
            _ProfileField(
              controller: _name,
              label: 'Full name',
              icon: Icons.person_outline_rounded,
              validator: _required,
            ),
            const SizedBox(height: 12),
            _ProfileField(
              controller: _username,
              label: 'Username',
              icon: Icons.alternate_email_rounded,
              helper: 'Optional · letters, numbers, dashes and underscores',
            ),
            const SizedBox(height: 12),
            _ProfileField(
              controller: _email,
              label: 'Email address',
              icon: Icons.mail_outline_rounded,
              keyboardType: TextInputType.emailAddress,
              validator: (value) => (value?.contains('@') ?? false)
                  ? null
                  : 'Enter a valid email address',
            ),
            const SizedBox(height: 12),
            _ProfileField(
              controller: _timezone,
              label: 'Time zone',
              icon: Icons.schedule_rounded,
              validator: _required,
            ),
            const SizedBox(height: 18),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _saving ? null : _save,
                child: Text(_saving ? 'Saving…' : 'Save profile'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _saving = false;

  @override
  void dispose() {
    _current.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_password.text != _confirmation.text) {
      _showError('The new passwords do not match.');
      return;
    }
    setState(() => _saving = true);
    try {
      await AppScope.read(context).updatePassword(
        currentPassword: _current.text,
        password: _password.text,
      );
      if (!mounted) return;
      Navigator.of(context).pop();
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Password changed successfully.')),
      );
    } on AppException catch (error) {
      if (mounted) _showError(error.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    return _AccountEditorScaffold(
      eyebrow: 'Security',
      title: 'Change password',
      child: Form(
        key: _formKey,
        child: Column(
          children: <Widget>[
            _PasswordField(controller: _current, label: 'Current password'),
            const SizedBox(height: 12),
            _PasswordField(controller: _password, label: 'New password'),
            const SizedBox(height: 12),
            _PasswordField(
              controller: _confirmation,
              label: 'Confirm new password',
            ),
            const SizedBox(height: 18),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _saving ? null : _save,
                child: Text(_saving ? 'Updating…' : 'Update password'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class DeleteAccountScreen extends StatefulWidget {
  const DeleteAccountScreen({super.key});

  @override
  State<DeleteAccountScreen> createState() => _DeleteAccountScreenState();
}

class _DeleteAccountScreenState extends State<DeleteAccountScreen> {
  final _formKey = GlobalKey<FormState>();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _saving = false;

  @override
  void dispose() {
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _delete() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_confirmation.text.trim().toUpperCase() != 'DELETE') {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Type DELETE to confirm.')));
      return;
    }
    setState(() => _saving = true);
    try {
      await AppScope.read(context)
          .deleteAccount(currentPassword: _password.text);
      if (!mounted) return;
      Navigator.of(context).popUntil((route) => route.isFirst);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Your account has been deactivated.')),
      );
    } on AppException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final colors = context.colors;
    return _AccountEditorScaffold(
      eyebrow: 'Account safety',
      title: 'Deactivate account',
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: colors.roseSoft,
                borderRadius: BorderRadius.circular(12),
              ),
              child: Text(
                'Your account will be signed out and marked inactive. Betly '
                'retains the record safely and does not permanently erase '
                'your prediction or billing history.',
                style: TextStyle(
                  fontFamily: AppTheme.bodyFamily,
                  fontSize: 11.5,
                  height: 1.5,
                  color: colors.rose,
                ),
              ),
            ),
            const SizedBox(height: 16),
            _PasswordField(controller: _password, label: 'Current password'),
            const SizedBox(height: 12),
            _ProfileField(
              controller: _confirmation,
              label: 'Type DELETE to confirm',
              icon: Icons.warning_amber_rounded,
              validator: _required,
            ),
            const SizedBox(height: 18),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: _saving ? null : _delete,
                style: FilledButton.styleFrom(
                  backgroundColor: colors.rose,
                  foregroundColor: Colors.white,
                ),
                icon: const Icon(Icons.person_off_outlined, size: 17),
                label: Text(_saving ? 'Deactivating…' : 'Deactivate account'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _AccountEditorScaffold extends StatelessWidget {
  const _AccountEditorScaffold({
    required this.eyebrow,
    required this.title,
    required this.child,
  });

  final String eyebrow;
  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 28),
          children: <Widget>[
            Row(
              children: <Widget>[
                HeaderIconButton(
                  icon: Icons.arrow_back_rounded,
                  onTap: () => Navigator.of(context).pop(),
                ),
              ],
            ),
            ScreenHeader(
              eyebrow: eyebrow,
              title: title,
              subtitle: 'Securely manage your Betly account.',
              padding: const EdgeInsets.fromLTRB(0, 18, 0, 0),
            ),
            const SizedBox(height: 18),
            AppCard(padding: const EdgeInsets.all(16), child: child),
          ],
        ),
      ),
    );
  }
}

class _ProfileField extends StatelessWidget {
  const _ProfileField({
    required this.controller,
    required this.label,
    required this.icon,
    this.keyboardType,
    this.validator,
    this.helper,
  });

  final TextEditingController controller;
  final String label;
  final IconData icon;
  final TextInputType? keyboardType;
  final String? Function(String?)? validator;
  final String? helper;

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      keyboardType: keyboardType,
      validator: validator,
      decoration: InputDecoration(
        labelText: label,
        helperText: helper,
        prefixIcon: Icon(icon, size: 18),
      ),
    );
  }
}

class _PasswordField extends StatelessWidget {
  const _PasswordField({required this.controller, required this.label});

  final TextEditingController controller;
  final String label;

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      obscureText: true,
      validator: (value) =>
          (value?.length ?? 0) < 8 ? 'At least 8 characters' : null,
      decoration: InputDecoration(
        labelText: label,
        prefixIcon: const Icon(Icons.lock_outline_rounded, size: 18),
      ),
    );
  }
}

String? _required(String? value) =>
    value == null || value.trim().isEmpty ? 'This field is required' : null;
