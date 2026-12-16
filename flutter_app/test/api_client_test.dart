import 'package:flutter_test/flutter_test.dart';
import 'package:vinotinto_flutter/api_client.dart';
import 'package:vinotinto_flutter/api_transport_contract.dart';

void main() {
  test('login obtains a CSRF token and sends it with credentials', () async {
    final transport = _FakeTransport([
      const ApiResponse(
        statusCode: 200,
        body: '{"user":null,"csrf_token":"session-token"}',
      ),
      const ApiResponse(
        statusCode: 200,
        body:
            '{"user":{"usuario":"mesero","nombre":"Mesero","rol":"Mesero"},"csrf_token":"login-token"}',
      ),
    ]);
    final client = ApiClient(
      baseUri: Uri.parse('http://127.0.0.1:8000'),
      transport: transport,
    );

    final user = await client.login(username: 'mesero', password: 'clave');

    expect(user['usuario'], 'mesero');
    expect(transport.requests, hasLength(2));
    expect(transport.requests[0].method, 'GET');
    expect(transport.requests[1].method, 'POST');
    expect(transport.requests[1].headers['X-CSRF-TOKEN'], 'session-token');
    expect(transport.requests[1].body, '{"usuario":"mesero","password":"clave"}');
  });

  test('API errors are exposed to the caller', () async {
    final client = ApiClient(
      transport: _FakeTransport([
        const ApiResponse(statusCode: 401, body: '{"message":"No autorizado."}'),
      ]),
    );

    await expectLater(
      client.session(),
      throwsA(
        isA<ApiException>().having(
          (error) => error.message,
          'message',
          'No autorizado.',
        ),
      ),
    );
  });
}

class _FakeTransport implements ApiTransport {
  _FakeTransport(this.responses);

  final List<ApiResponse> responses;
  final List<_RecordedRequest> requests = [];

  @override
  Future<ApiResponse> send({
    required Uri uri,
    required String method,
    required Map<String, String> headers,
    String? body,
  }) async {
    requests.add(
      _RecordedRequest(method: method, headers: headers, body: body),
    );
    return responses.removeAt(0);
  }

  @override
  void close() {}
}

class _RecordedRequest {
  const _RecordedRequest({
    required this.method,
    required this.headers,
    this.body,
  });

  final String method;
  final Map<String, String> headers;
  final String? body;
}
