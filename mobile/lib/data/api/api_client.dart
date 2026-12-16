import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../app_exception.dart';

class ApiClient {
  ApiClient({
    required String baseUrl,
    http.Client? client,
    this.timeout = const Duration(seconds: 15),
    this.onNetworkFailure,
  }) : _baseUri = Uri.parse(baseUrl.endsWith('/') ? baseUrl : '$baseUrl/'),
       _client = client ?? http.Client();

  final Uri _baseUri;
  final http.Client _client;
  final Duration timeout;
  final void Function(AppException error)? onNetworkFailure;
  String? accessToken;

  Future<Map<String, dynamic>> get(String path) => _request('GET', path);

  Future<Map<String, dynamic>> post(
    String path,
    Map<String, dynamic> body, {
    Duration? requestTimeout,
  }) => _request('POST', path, body: body, requestTimeout: requestTimeout);

  Future<Map<String, dynamic>> patch(
    String path, [
    Map<String, dynamic>? body,
  ]) => _request('PATCH', path, body: body);

  Future<Map<String, dynamic>> put(String path, Map<String, dynamic> body) =>
      _request('PUT', path, body: body);

  Future<Map<String, dynamic>> delete(
    String path, {
    Map<String, dynamic>? body,
  }) => _request('DELETE', path, body: body);

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    Duration? requestTimeout,
  }) async {
    final uri = _baseUri.resolve(path.replaceFirst(RegExp(r'^/'), ''));
    final effectiveTimeout = requestTimeout ?? timeout;
    try {
      final headers = <String, String>{
        'Accept': 'application/json',
        if (body != null) 'Content-Type': 'application/json',
        if (accessToken != null) 'Authorization': 'Bearer $accessToken',
      };
      final request = http.Request(method, uri)..headers.addAll(headers);
      if (body != null) {
        request.body = jsonEncode(body);
      }
      final streamed = await _client.send(request).timeout(effectiveTimeout);
      final response = await http.Response.fromStream(streamed)
          .timeout(effectiveTimeout);
      final decoded = _decode(response.body);
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw AppException(
          _errorMessage(decoded, response.statusCode),
          statusCode: response.statusCode,
          sessionRevoked: decoded['error'] == 'session_revoked',
        );
      }
      return decoded;
    } on AppException {
      rethrow;
    } on TimeoutException catch (error) {
      throw _networkFailure(
        AppException(
          'The server took too long to respond. Check your connection and try again.',
          cause: error,
          isNetworkError: true,
        ),
      );
    } on SocketException catch (error) {
      throw _networkFailure(
        AppException(
          'Unable to reach Betly. Check your connection and try again.',
          cause: error,
          isNetworkError: true,
        ),
      );
    } on HttpException catch (error) {
      throw _networkFailure(
        AppException(
          'A network error occurred. Check your connection and try again.',
          cause: error,
          isNetworkError: true,
        ),
      );
    } on FormatException catch (error) {
      throw AppException(
        'The server returned an unreadable response.',
        cause: error,
      );
    } catch (error) {
      throw _networkFailure(
        AppException(
          'Unable to reach Betly. Check your connection and try again.',
          cause: error,
          isNetworkError: true,
        ),
      );
    }
  }

  AppException _networkFailure(AppException error) {
    onNetworkFailure?.call(error);
    return error;
  }

  Map<String, dynamic> _decode(String body) {
    if (body.trim().isEmpty) {
      return const <String, dynamic>{};
    }
    final decoded = jsonDecode(body);
    if (decoded is Map<String, dynamic>) {
      return decoded;
    }
    if (decoded is Map) {
      return decoded.map((key, value) => MapEntry('$key', value));
    }
    if (decoded is List) {
      return <String, dynamic>{'data': decoded};
    }
    throw const FormatException('Expected a JSON object');
  }

  String _errorMessage(Map<String, dynamic> json, int statusCode) {
    final message = json['message'];
    if (message is String && message.trim().isNotEmpty) {
      return message.trim();
    }
    final errors = json['errors'];
    if (errors is Map) {
      for (final value in errors.values) {
        if (value is List && value.isNotEmpty) {
          return '${value.first}';
        }
        if (value is String && value.isNotEmpty) {
          return value;
        }
      }
    }
    return switch (statusCode) {
      401 => 'Your session has expired. Sign in again.',
      403 => 'You do not have access to this action.',
      404 => 'The requested Betly service is unavailable.',
      422 => 'Check the information you entered and try again.',
      >= 500 => 'Betly is temporarily unavailable. Please try again.',
      _ => 'The request could not be completed.',
    };
  }
}
