import '../../core/utils/media_url.dart';

class ProductModel {
  final int id;
  final int? categoryId;
  final String name;
  final String? description;
  final double price;
  final String? imageUrl;
  final int quantity;
  final bool isAvailable;
  final String stockStatus;
  final bool isFeatured;
  final bool trackStock;

  const ProductModel({
    required this.id,
    required this.categoryId,
    required this.name,
    this.description,
    required this.price,
    this.imageUrl,
    required this.quantity,
    required this.isAvailable,
    required this.stockStatus,
    required this.isFeatured,
    required this.trackStock,
  });

  factory ProductModel.fromJson(Map<String, dynamic> json) {
    return ProductModel(
      id: json['id'] as int,
      categoryId: int.tryParse(json['category_id'].toString()),
      name: json['name']?.toString() ?? '',
      description: json['description']?.toString(),
      price: double.tryParse(json['price'].toString()) ?? 0.0,
      imageUrl: normalizeMediaUrl(json['image_url']?.toString()),
      quantity: int.tryParse(json['quantity'].toString()) ?? 0,
      isAvailable: json['is_available'] == true || json['is_available'] == 1,
      stockStatus: json['stock_status']?.toString() ?? 'out_of_stock',
      isFeatured: json['is_featured'] == true || json['is_featured'] == 1,
      trackStock: json['track_stock'] == true || json['track_stock'] == 1,
    );
  }

  ProductModel copyWith({
    int? id,
    int? categoryId,
    String? name,
    String? description,
    double? price,
    String? imageUrl,
    int? quantity,
    bool? isAvailable,
    String? stockStatus,
    bool? isFeatured,
    bool? trackStock,
  }) {
    return ProductModel(
      id: id ?? this.id,
      categoryId: categoryId ?? this.categoryId,
      name: name ?? this.name,
      description: description ?? this.description,
      price: price ?? this.price,
      imageUrl: imageUrl ?? this.imageUrl,
      quantity: quantity ?? this.quantity,
      isAvailable: isAvailable ?? this.isAvailable,
      stockStatus: stockStatus ?? this.stockStatus,
      isFeatured: isFeatured ?? this.isFeatured,
      trackStock: trackStock ?? this.trackStock,
    );
  }
}
