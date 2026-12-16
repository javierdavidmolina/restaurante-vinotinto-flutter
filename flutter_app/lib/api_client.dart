import 'dart:convert';

import 'api_transport_contract.dart';
import 'api_transport_stub.dart'
    if (dart.library.io) 'api_transport_io.dart'
    if (dart.library.html) 'api_transport_web.dart' as platform;

class ApiException implements Exception {
  const ApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({Uri? baseUri, ApiTransport? transport})
    : _baseUri = baseUri ?? Uri.parse(_configuredBaseUrl),
      _transport = transport ?? platform.createApiTransport();

  static const _configuredBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://127.0.0.1:8000',
  );

  final Uri _baseUri;
  final ApiTransport _transport;
  String? _csrfToken;

  Future<Map<String, dynamic>?> session() async {
    final payload = await _request('GET', '/api/session');
    _csrfToken = payload['csrf_token'] as String?;
    final user = payload['user'];
    return user is Map<String, dynamic> ? user : null;
  }

  Future<Map<String, dynamic>> login({
    required String username,
    required String password,
  }) async {
    if (_csrfToken == null) {
      await session();
    }

    final payload = await _request(
      'POST',
      '/api/login',
      data: {'usuario': username, 'password': password},
      csrfProtected: true,
    );
    _csrfToken = payload['csrf_token'] as String?;
    final user = payload['user'];
    if (user is! Map<String, dynamic>) {
      throw const ApiException('La respuesta de inicio de sesión no es válida.');
    }
    return user;
  }

  Future<Map<String, dynamic>> dashboard() => _request('GET', '/api/dashboard');

  Future<void> logout() async {
    await _request('POST', '/api/logout', csrfProtected: true);
    _csrfToken = null;
  }

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? data,
    bool csrfProtected = false,
  }) async {
    final headers = <String, String>{'Accept': 'application/json'};
    if (csrfProtected) {
      final token = _csrfToken;
      if (token == null) {
        throw const ApiException('No se pudo obtener el token de seguridad.');
      }
      headers['X-CSRF-TOKEN'] = token;
    }

    final response = await _transport.send(
      uri: _baseUri.resolve(path),
      method: method,
      headers: headers,
      body: data == null ? null : jsonEncode(data),
    );

    dynamic decoded;
    if (response.body.isNotEmpty) {
      try {
        decoded = jsonDecode(response.body);
      } on FormatException {
        throw ApiException(
          'El servidor devolvió una respuesta inválida (HTTP ${response.statusCode}).',
          statusCode: response.statusCode,
        );
      }
    }

    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _errorMessage(decoded, response.statusCode),
        statusCode: response.statusCode,
      );
    }
    if (decoded is! Map<String, dynamic>) {
      throw ApiException(
        'El servidor devolvió una respuesta inesperada (HTTP ${response.statusCode}).',
        statusCode: response.statusCode,
      );
    }

    return decoded;
  }

  String _errorMessage(dynamic payload, int statusCode) {
    if (payload is Map<String, dynamic>) {
      final message = payload['message'];
      if (message is String && message.isNotEmpty) {
        return message;
      }
      final errors = payload['errors'];
      if (errors is Map<String, dynamic>) {
        for (final value in errors.values) {
          if (value is List && value.isNotEmpty && value.first is String) {
            return value.first as String;
          }
        }
      }
    }
    return 'La solicitud falló (HTTP $statusCode).';
  }

  void close() => _transport.close();
}
