import '../../core/utils/media_url.dart';

class OrderItemModel {
  final int id;
  final int productId;
  final String productName;
  final double unitPrice;
  final int quantity;
  final double subtotal;
  final String? imageUrl;
  final Map<String, dynamic> variantLabels;

  OrderItemModel({
    required this.id,
    required this.productId,
    required this.productName,
    required this.unitPrice,
    required this.quantity,
    required this.subtotal,
    this.imageUrl,
    required this.variantLabels,
  });

  factory OrderItemModel.fromJson(Map<String, dynamic> json) {
    return OrderItemModel(
      id: json['id'],
      productId: json['product_id'],
      productName: json['product_name'],
      unitPrice: double.tryParse(json['unit_price'].toString()) ?? 0.0,
      quantity: int.tryParse(json['quantity'].toString()) ?? 0,
      subtotal: double.tryParse(json['subtotal'].toString()) ?? 0.0,
      imageUrl: normalizeMediaUrl(json['image_url']?.toString()),
      variantLabels: Map<String, dynamic>.from(json['variant_labels'] ?? {}),
    );
  }
}
