import 'package:http/browser_client.dart';
import 'package:http/http.dart' as http;

import 'api_transport_contract.dart';

ApiTransport createApiTransport() => _WebApiTransport();

class _WebApiTransport implements ApiTransport {
  final BrowserClient _client = BrowserClient()..withCredentials = true;

  @override
  Future<ApiResponse> send({
    required Uri uri,
    required String method,
    required Map<String, String> headers,
    String? body,
  }) async {
    final request = http.Request(method, uri)..headers.addAll(headers);
    if (body != null) {
      request.headers['Content-Type'] = 'application/json';
      request.body = body;
    }

    final response = await _client.send(request);
    return ApiResponse(
      statusCode: response.statusCode,
      body: await response.stream.bytesToString(),
    );
  }

  @override
  void close() {
    _client.close();
  }
}
