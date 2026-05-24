import 'order_model.dart';
import 'pagination_meta.dart';

class OrderListResponse {
  final List<OrderModel> items;
  final PaginationMeta meta;

  const OrderListResponse({required this.items, required this.meta});

  factory OrderListResponse.fromJson(Map<String, dynamic> json) {
    final rawData = json['data'];
    final List<dynamic> items = (rawData is Map<String, dynamic>)
        ? (rawData['data'] as List<dynamic>? ?? [])
        : (rawData as List<dynamic>? ?? []);

    return OrderListResponse(
      items: items
          .map((item) => OrderModel.fromJson(Map<String, dynamic>.from(item)))
          .toList(),
      meta: PaginationMeta.fromJson(Map<String, dynamic>.from(json['meta'] ?? {})),
    );
  }
}
