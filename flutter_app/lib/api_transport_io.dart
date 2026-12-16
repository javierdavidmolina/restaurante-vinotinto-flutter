import 'dart:convert';
import 'dart:io';

import 'api_transport_contract.dart';

ApiTransport createApiTransport() => _IoApiTransport();

class _IoApiTransport implements ApiTransport {
  final HttpClient _client = HttpClient();
  final Map<String, String> _cookies = {};

  @override
  Future<ApiResponse> send({
    required Uri uri,
    required String method,
    required Map<String, String> headers,
    String? body,
  }) async {
    final request = await _client.openUrl(method, uri);
    for (final entry in headers.entries) {
      request.headers.set(entry.key, entry.value);
    }

    if (_cookies.isNotEmpty) {
      request.headers.set(
        HttpHeaders.cookieHeader,
        _cookies.entries.map((entry) => '${entry.key}=${entry.value}').join('; '),
      );
    }

    if (body != null) {
      request.headers.set(HttpHeaders.contentTypeHeader, 'application/json');
      request.write(body);
    }

    final response = await request.close();
    for (final cookie in response.cookies) {
      if (cookie.value.isEmpty) {
        _cookies.remove(cookie.name);
      } else {
        _cookies[cookie.name] = cookie.value;
      }
    }

    return ApiResponse(
      statusCode: response.statusCode,
      body: await utf8.decoder.bind(response).join(),
    );
  }

  @override
  void close() {
    _client.close(force: true);
  }
}
