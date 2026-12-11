import 'dart:async';

import 'package:flutter/services.dart';

import 'package:material_ui/material_ui.dart';

import 'app.dart';
import 'core/config/app_config.dart';
import 'core/config/api_config_service.dart';
import 'core/notifications/push_notifications.dart';
import 'core/updates/code_push_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
  AppConfig.apiBaseUrl = await ApiConfigService.resolve();
  unawaited(PushNotifications.instance.initialize());
  unawaited(CodePushService.instance.checkForUpdate());
  runApp(const BetlyApp());
}
