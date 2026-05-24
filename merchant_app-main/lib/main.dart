import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'data/repositories/auth_repository.dart';
import 'data/repositories/dashboard_repository.dart';
import 'data/repositories/order_repository.dart';
import 'data/repositories/product_repository.dart';
import 'data/services/api_client.dart';
import 'domain/providers/auth_provider.dart';
import 'domain/providers/dashboard_provider.dart';
import 'domain/providers/order_provider.dart';
import 'domain/providers/product_provider.dart';
import 'presentation/screens/auth/login_screen.dart';
import 'presentation/screens/main_shell.dart';
import 'presentation/theme/app_theme.dart';
import 'presentation/widgets/modern_ui.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();

  final apiClient = ApiClient();
  final authRepository = AuthRepository(apiClient);
  final dashboardRepository = DashboardRepository(apiClient);
  final orderRepository = OrderRepository(apiClient);
  final productRepository = ProductRepository(apiClient);

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AuthProvider(authRepository)),
        ChangeNotifierProvider(
          create: (_) => DashboardProvider(dashboardRepository),
        ),
        ChangeNotifierProvider(create: (_) => OrderProvider(orderRepository)),
        ChangeNotifierProvider(
          create: (_) => ProductProvider(productRepository),
        ),
      ],
      child: const MerchantApp(),
    ),
  );
}

class MerchantApp extends StatelessWidget {
  const MerchantApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Canzi Merchant',
      theme: AppTheme.lightTheme,
      debugShowCheckedModeBanner: false,
      home: Consumer<AuthProvider>(
        builder: (context, auth, _) {
          if (auth.status == AuthStatus.unknown) {
            return const Scaffold(
              body: PageBackdrop(
                child: Center(
                  child: AnimatedReveal(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        CanziMark(size: 68),
                        SizedBox(height: 22),
                        SizedBox(
                          width: 28,
                          height: 28,
                          child: CircularProgressIndicator(strokeWidth: 2.4),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            );
          }

          if (auth.status == AuthStatus.authenticated) {
            return const MainShell();
          }

          return const LoginScreen();
        },
      ),
    );
  }
}
