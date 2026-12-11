class AppException implements Exception {
  const AppException(
    this.message, {
    this.statusCode,
    this.cause,
    this.sessionRevoked = false,
  });

  final String message;
  final int? statusCode;
  final Object? cause;
  final bool sessionRevoked;

  @override
  String toString() => message;
}
