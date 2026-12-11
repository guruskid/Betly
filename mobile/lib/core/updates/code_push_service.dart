import 'package:flutter/foundation.dart';
import 'package:shorebird_code_push/shorebird_code_push.dart';

/// Optional OTA patch client. Shorebird's engine already checks for and applies
/// patches in the background; this class only logs status and can be extended
/// to show an in-app "update downloaded, restart to apply" prompt.
class CodePushService {
  CodePushService._();

  static final CodePushService instance = CodePushService._();

  final ShorebirdUpdater _updater = ShorebirdUpdater();

  bool get isAvailable => _updater.isAvailable;

  Future<void> checkForUpdate() async {
    if (!_updater.isAvailable) {
      return;
    }

    try {
      final patch = await _updater.readCurrentPatch();
      final status = await _updater.checkForUpdate();
      debugPrint(
        'Shorebird patch=${patch?.number ?? 'none'} status=${status.name}',
      );

      if (status == UpdateStatus.outdated) {
        await _updater.update();
        debugPrint('Shorebird patch downloaded; it applies on next launch.');
      }
    } catch (error) {
      debugPrint('Shorebird update check failed: $error');
    }
  }
}
