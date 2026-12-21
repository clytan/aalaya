import 'package:flutter/material.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:app_links/app_links.dart';
import 'dart:async';

const String _baseUrl = 'https://aalaya.info';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const MyApp());
}

class MyApp extends StatelessWidget {
  const MyApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Aalaya',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFFBD2D6B)),
        useMaterial3: true,
      ),
      home: const WebViewScreen(),
    );
  }
}

class WebViewScreen extends StatefulWidget {
  const WebViewScreen({super.key});

  @override
  State<WebViewScreen> createState() => _WebViewScreenState();
}

class _WebViewScreenState extends State<WebViewScreen> {
  late final WebViewController _controller;
  late final AppLinks _appLinks;
  StreamSubscription<Uri>? _linkSubscription;

  @override
  void initState() {
    super.initState();
    _initializeWebView();
    _handleDeepLinks();
  }

  /// Sets up app_links to capture deep links on cold start and while running.
  Future<void> _handleDeepLinks() async {
    _appLinks = AppLinks();

    // Cold start: app opened via deep link
    final initialUri = await _appLinks.getInitialLink();
    if (initialUri != null) {
      _loadUrl(initialUri.toString());
    }

    // Warm start: app already running, new deep link received
    _linkSubscription = _appLinks.uriLinkStream.listen((uri) {
      _loadUrl(uri.toString());
    });
  }

  /// Loads any aalaya.info URL directly in the WebView.
  /// All http/https links (including external ones) open inside the app.
  void _loadUrl(String url) {
    if (!mounted) return;
    final uri = Uri.tryParse(url);
    if (uri == null) return;
    if (uri.scheme == 'http' || uri.scheme == 'https') {
      _controller.loadRequest(uri);
    }
  }

  /// Opens tel:, upi:, phonepe:, whatsapp: ... in the matching app.
  ///
  /// Launches directly rather than asking canLaunchUrl first: Android and iOS
  /// answer "no" for any scheme not declared in the app, which made the UPI
  /// buttons on the payment page do nothing.
  Future<void> _openExternally(String url) async {
    try {
      final opened = await launchUrl(
        Uri.parse(_unwrapIntent(url)),
        mode: LaunchMode.externalApplication,
      );
      if (opened) return;
    } catch (_) {
      // No app installed for this link; fall through to the message.
    }
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('No app found on this phone to open this link.')),
    );
  }

  /// intent://pay?pa=x#Intent;scheme=upi;package=...;end → upi://pay?pa=x
  String _unwrapIntent(String url) {
    if (!url.startsWith('intent:')) return url;
    final parts = url.split('#Intent;');
    final scheme = parts.length > 1
        ? RegExp(r'(?:^|;)scheme=([^;]+)').firstMatch(parts[1])?.group(1)
        : null;
    return scheme == null ? url : parts[0].replaceFirst('intent:', '$scheme:');
  }

  void _initializeWebView() {
    _controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(const Color(0xFF000000))
      ..setNavigationDelegate(
        NavigationDelegate(
          onNavigationRequest: (NavigationRequest request) async {
            final Uri uri = Uri.parse(request.url);
            final String url = request.url.toLowerCase();

            // Send file downloads to external app
            if (url.endsWith('.pdf') ||
                url.endsWith('.vcf') ||
                url.endsWith('.apk') ||
                url.contains('download') ||
                uri.scheme == 'blob') {
              if (await canLaunchUrl(uri)) {
                await launchUrl(uri, mode: LaunchMode.externalApplication);
              }
              return NavigationDecision.prevent;
            }

            // All http/https URLs (including external) load inside the WebView
            if (uri.scheme == 'http' || uri.scheme == 'https') {
              return NavigationDecision.navigate;
            }

            // about:blank, data: etc. are used by payment pages inside frames
            if (uri.scheme == 'about' || uri.scheme == 'data') {
              return NavigationDecision.navigate;
            }

            // tel:, mailto:, whatsapp:, UPI apps etc. → external app
            await _openExternally(request.url);
            return NavigationDecision.prevent;
          },
        ),
      )
      ..loadRequest(Uri.parse(_baseUrl));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: WebViewWidget(controller: _controller),
      ),
    );
  }

  @override
  void dispose() {
    _linkSubscription?.cancel();
    super.dispose();
  }
}
