class ApiResponse {
  const ApiResponse({required this.statusCode, required this.body});

  final int statusCode;
  final String body;
}

abstract class ApiTransport {
  Future<ApiResponse> send({
    required Uri uri,
    required String method,
    required Map<String, String> headers,
    String? body,
  });

  void close();
}
