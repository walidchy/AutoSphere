import 'package:flutter/foundation.dart';

class ApiConstants {
  // Override for physical devices:
  // flutter run --dart-define=API_BASE_URL=http://192.168.1.x:8000/api
  static const String _configuredBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
  );

  static String get baseUrl {
    if (_configuredBaseUrl.isNotEmpty) {
      return _configuredBaseUrl;
    }

    if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
      return 'http://10.0.2.2:8000/api';
    }

    return 'http://127.0.0.1:8000/api';
  }

  static Uri get baseUri => Uri.parse(baseUrl);

  static String get baseOrigin {
    final port = baseUri.hasPort ? ':${baseUri.port}' : '';
    return '${baseUri.scheme}://${baseUri.host}$port';
  }

  // Auth Endpoints
  static const String login = '/mobile/auth/login';
  static const String logout = '/mobile/auth/logout';
  static const String me = '/mobile/auth/me';
  static const String profile = '/mobile/auth/profile';
  static const String password = '/mobile/auth/password';
  static const String avatar = '/mobile/auth/avatar';

  // Merchant Endpoints
  static const String merchantDashboard = '/mobile/merchant/dashboard';
  static const String merchantReports = '/mobile/merchant/reports';
  static const String merchantOrders = '/mobile/merchant/orders';
  static const String merchantProducts = '/mobile/merchant/products';
  static const String merchantCategories = '/mobile/merchant/categories';
  static const String merchantStore = '/mobile/merchant/store';
}
