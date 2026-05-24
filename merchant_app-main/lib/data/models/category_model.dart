class CategoryModel {
  final int id;
  final String name;
  final int sortOrder;
  final int productsCount;

  const CategoryModel({
    required this.id,
    required this.name,
    required this.sortOrder,
    required this.productsCount,
  });

  factory CategoryModel.fromJson(Map<String, dynamic> json) {
    return CategoryModel(
      id: json['id'] as int,
      name: json['name']?.toString() ?? '',
      sortOrder: int.tryParse(json['sort_order'].toString()) ?? 0,
      productsCount: int.tryParse(json['products_count'].toString()) ?? 0,
    );
  }
}
