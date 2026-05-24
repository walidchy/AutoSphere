import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

import 'package:merchant_app/data/repositories/product_repository.dart';
import 'package:merchant_app/data/services/api_client.dart';
import 'package:merchant_app/domain/providers/product_provider.dart';
import 'package:merchant_app/presentation/screens/products/product_editor_screen.dart';

void main() {
  testWidgets('renders product editor form', (WidgetTester tester) async {
    final provider = ProductProvider(ProductRepository(ApiClient()));

    await tester.pumpWidget(
      ChangeNotifierProvider<ProductProvider>.value(
        value: provider,
        child: const MaterialApp(
          home: ProductEditorScreen(categories: []),
        ),
      ),
    );

    expect(find.text('New Product'), findsOneWidget);
    expect(find.byType(ElevatedButton), findsOneWidget);
    expect(find.byType(TextFormField), findsWidgets);
  });
}
