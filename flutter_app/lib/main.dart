import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:qr_flutter/qr_flutter.dart';

import 'api_client.dart';

void main() {
  runApp(VinotintoApp(apiClient: ApiClient()));
}

class VinotintoApp extends StatefulWidget {
  const VinotintoApp({super.key, required this.apiClient});

  final ApiClient apiClient;

  @override
  State<VinotintoApp> createState() => _VinotintoAppState();
}

class _VinotintoAppState extends State<VinotintoApp> {
  Map<String, dynamic>? _user;
  Map<String, dynamic>? _dashboard;
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _restoreSession();
  }

  @override
  void dispose() {
    widget.apiClient.close();
    super.dispose();
  }

  Future<void> _restoreSession() async {
    try {
      final user = await widget.apiClient.session();
      if (!mounted) return;
      setState(() {
        _user = user;
      });
      final dashboard = user == null ? null : await widget.apiClient.dashboard();
      if (!mounted) return;
      setState(() {
        _dashboard = dashboard;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.toString();
        _loading = false;
      });
    }
  }

  Future<void> _signIn(String username, String password) async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final user = await widget.apiClient.login(
        username: username,
        password: password,
      );
      if (!mounted) return;
      setState(() {
        _user = user;
      });
      final dashboard = await widget.apiClient.dashboard();
      if (!mounted) return;
      setState(() {
        _dashboard = dashboard;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.toString();
        _loading = false;
      });
    }
  }

  Future<void> _signOut() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await widget.apiClient.logout();
      if (!mounted) return;
      setState(() {
        _user = null;
        _dashboard = null;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.toString();
        _loading = false;
      });
    }
  }

  void _showQrCode() {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Abrir en el teléfono'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text(
              'Conecta el teléfono a la misma red Wi-Fi y escanea este código.',
            ),
            const SizedBox(height: 16),
            QrImageView(data: Uri.base.toString(), size: 220),
            SelectableText(Uri.base.toString()),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cerrar'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Restaurante Vinotinto',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(
          seedColor: const Color(0xFF7B1E3A),
          brightness: Brightness.light,
        ),
        useMaterial3: true,
      ),
      home: Scaffold(
        appBar: AppBar(
          title: const Text('Restaurante Vinotinto'),
          actions: [
            if (kIsWeb)
              IconButton(
                tooltip: 'Mostrar QR para el teléfono',
                onPressed: _showQrCode,
                icon: const Icon(Icons.qr_code_2),
              ),
            if (_user != null)
              IconButton(
                tooltip: 'Cerrar sesión',
                onPressed: _loading ? null : _signOut,
                icon: const Icon(Icons.logout),
              ),
          ],
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : _user == null
            ? LoginForm(onSubmit: _signIn, error: _error)
            : DashboardView(
                user: _user!,
                dashboard: _dashboard ?? const {},
                error: _error,
              ),
      ),
    );
  }
}

class LoginForm extends StatefulWidget {
  const LoginForm({super.key, required this.onSubmit, this.error});

  final Future<void> Function(String username, String password) onSubmit;
  final String? error;

  @override
  State<LoginForm> createState() => _LoginFormState();
}

class _LoginFormState extends State<LoginForm> {
  final _formKey = GlobalKey<FormState>();
  final _usernameController = TextEditingController();
  final _passwordController = TextEditingController();

  @override
  void dispose() {
    _usernameController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 420),
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Icon(Icons.restaurant, size: 56),
                const SizedBox(height: 12),
                Text(
                  'Iniciar sesión',
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(height: 24),
                TextFormField(
                  controller: _usernameController,
                  decoration: const InputDecoration(
                    labelText: 'Usuario',
                    border: OutlineInputBorder(),
                  ),
                  textInputAction: TextInputAction.next,
                  validator: (value) => value == null || value.trim().isEmpty
                      ? 'Ingresa tu usuario.'
                      : null,
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _passwordController,
                  decoration: const InputDecoration(
                    labelText: 'Contraseña',
                    border: OutlineInputBorder(),
                  ),
                  obscureText: true,
                  onFieldSubmitted: (_) => _submit(),
                  validator: (value) => value == null || value.isEmpty
                      ? 'Ingresa tu contraseña.'
                      : null,
                ),
                if (widget.error != null) ...[
                  const SizedBox(height: 16),
                  Text(
                    widget.error!,
                    style: TextStyle(color: Theme.of(context).colorScheme.error),
                    textAlign: TextAlign.center,
                  ),
                ],
                const SizedBox(height: 20),
                FilledButton(
                  onPressed: _submit,
                  child: const Text('Entrar'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    await widget.onSubmit(
      _usernameController.text.trim(),
      _passwordController.text,
    );
  }
}

class DashboardView extends StatelessWidget {
  const DashboardView({
    super.key,
    required this.user,
    required this.dashboard,
    this.error,
  });

  final Map<String, dynamic> user;
  final Map<String, dynamic> dashboard;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final counts = <String, dynamic>{
      'Pedidos activos': dashboard['pedidosActivos'] ?? 0,
      'Reservas de hoy': dashboard['reservasHoy'] ?? 0,
      'Novedades abiertas': dashboard['novedadesAbiertas'] ?? 0,
    };

    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Text(
          'Hola, ${user['nombre'] ?? user['usuario'] ?? 'equipo'}',
          style: Theme.of(context).textTheme.headlineSmall,
        ),
        Text('Rol: ${user['rol'] ?? 'Sin rol'}'),
        if (error != null) ...[
          const SizedBox(height: 12),
          Text(
            error!,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
        ],
        const SizedBox(height: 20),
        for (final entry in counts.entries)
          Card(
            child: ListTile(
              leading: const Icon(Icons.restaurant_menu),
              title: Text(entry.key),
              trailing: Text(
                '${entry.value}',
                style: Theme.of(context).textTheme.titleLarge,
              ),
            ),
          ),
      ],
    );
  }
}
