import 'order_item_model.dart';

class OrderModel {
  final int id;
  final String customerName;
  final String? phone;
  final String? address;
  final String? notes;
  final String status;
  final double totalPrice;
  final List<OrderItemModel> items;
  final DateTime createdAt;

  OrderModel({
    required this.id,
    required this.customerName,
    this.phone,
    this.address,
    this.notes,
    required this.status,
    required this.totalPrice,
    required this.items,
    required this.createdAt,
  });

  factory OrderModel.fromJson(Map<String, dynamic> json) {
    return OrderModel(
      id: json['id'],
      customerName: json['customer_name'] ?? 'Guest',
      phone: json['phone'],
      address: json['address'],
      notes: json['notes'],
      status: json['status'] ?? 'pending',
      totalPrice: double.tryParse(json['total_price'].toString()) ?? 0.0,
      items: (json['items'] as List?)
              ?.map((i) => OrderItemModel.fromJson(i))
              .toList() ??
          [],
      createdAt: DateTime.parse(json['created_at']),
    );
  }
}
