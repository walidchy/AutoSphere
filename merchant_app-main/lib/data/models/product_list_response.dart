import 'pagination_meta.dart';
import 'product_model.dart';

class ProductListResponse {
  final List<ProductModel> items;
  final PaginationMeta meta;

  const ProductListResponse({required this.items, required this.meta});

  factory ProductListResponse.fromJson(Map<String, dynamic> json) {
    final rawData = json['data'];
    final List<dynamic> items = (rawData is Map<String, dynamic>)
        ? (rawData['data'] as List<dynamic>? ?? [])
        : (rawData as List<dynamic>? ?? []);

    return ProductListResponse(
      items: items
          .map((item) => ProductModel.fromJson(Map<String, dynamic>.from(item)))
          .toList(),
      meta: PaginationMeta.fromJson(Map<String, dynamic>.from(json['meta'] ?? {})),
    );
  }
}
