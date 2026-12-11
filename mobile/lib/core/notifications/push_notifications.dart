import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

/// Handles pushes while the app is terminated or in the background.
@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  try {
    await Firebase.initializeApp();
  } catch (error) {
    debugPrint('FCM background handler could not initialise: $error');
  }
}

/// Thin wrapper around Firebase Messaging and local foreground notifications.
///
/// Firebase is optional at runtime: if the project configuration files are
/// missing, [initialize] logs the error and the app keeps working without push.
class PushNotifications {
  PushNotifications._();

  static final PushNotifications instance = PushNotifications._();

  final FlutterLocalNotificationsPlugin _local =
      FlutterLocalNotificationsPlugin();
  final StreamController<String> _tokens = StreamController<String>.broadcast();

  bool _initialized = false;
  bool _available = false;
  String? _token;

  bool get available => _available;
  String? get token => _token;
  Stream<String> get tokens => _tokens.stream;

  String get platform =>
      defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android';

  Future<void> initialize() async {
    if (_initialized) {
      return;
    }
    _initialized = true;

    try {
      await Firebase.initializeApp();
      _available = true;
    } catch (error) {
      debugPrint('Firebase is not configured; native push is disabled: $error');
      return;
    }

    FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);

    try {
      await FirebaseMessaging.instance
          .setForegroundNotificationPresentationOptions(
            alert: true,
            badge: true,
            sound: true,
          );
      await FirebaseMessaging.instance.requestPermission(
        alert: true,
        badge: true,
        sound: true,
      );
      await _prepareLocalNotifications();
      FirebaseMessaging.onMessage.listen(_showForeground);
      // ignore: deprecated_member_use
      _token = await FirebaseMessaging.instance.getToken();
      if (_token != null) {
        _tokens.add(_token!);
      }
      // ignore: deprecated_member_use
      FirebaseMessaging.instance.onTokenRefresh.listen((token) {
        _token = token;
        _tokens.add(token);
      });
    } catch (error) {
      debugPrint('Could not start Firebase Messaging: $error');
    }
  }

  Future<String?> currentToken() async {
    if (!_available) {
      return null;
    }
    // ignore: deprecated_member_use
    _token ??= await FirebaseMessaging.instance.getToken();
    return _token;
  }

  Future<void> _prepareLocalNotifications() async {
    if (kIsWeb) {
      return;
    }

    const settings = InitializationSettings(
      android: AndroidInitializationSettings('@mipmap/ic_launcher'),
      iOS: DarwinInitializationSettings(),
    );
    await _local.initialize(settings: settings);

    if (defaultTargetPlatform == TargetPlatform.android) {
      await _local
          .resolvePlatformSpecificImplementation<
            AndroidFlutterLocalNotificationsPlugin
          >()
          ?.createNotificationChannel(
            const AndroidNotificationChannel(
              'betly_default',
              'Betly notifications',
              description:
                  'New predictions, settled picks and account updates.',
              importance: Importance.high,
            ),
          );
    }
  }

  Future<void> _showForeground(RemoteMessage message) async {
    final notification = message.notification;

    if (notification == null ||
        defaultTargetPlatform != TargetPlatform.android) {
      return;
    }

    await _local.show(
      id: notification.hashCode,
      title: notification.title,
      body: notification.body,
      notificationDetails: const NotificationDetails(
        android: AndroidNotificationDetails(
          'betly_default',
          'Betly notifications',
          channelDescription:
              'New predictions, settled picks and account updates.',
          importance: Importance.high,
          priority: Priority.high,
          icon: '@mipmap/ic_launcher',
        ),
      ),
    );
  }
}
