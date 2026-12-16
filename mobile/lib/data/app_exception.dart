class AppException implements Exception {
  const AppException(
    this.message, {
    this.statusCode,
    this.cause,
    this.sessionRevoked = false,
    this.isNetworkError = false,
  });

  final String message;
  final int? statusCode;
  final Object? cause;
  final bool sessionRevoked;

  /// True when the request never reached the server (offline, timeout, socket).
  final bool isNetworkError;

  @override
  String toString() => message;
}
