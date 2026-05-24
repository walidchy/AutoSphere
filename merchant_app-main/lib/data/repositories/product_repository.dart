import 'package:dio/dio.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/constants/api_constants.dart';
import '../models/category_model.dart';
import '../models/product_list_response.dart';
import '../models/product_model.dart';
import '../services/api_client.dart';

class ProductRepository {
  final ApiClient apiClient;

  ProductRepository(this.apiClient);

  Future<ProductListResponse> fetchProducts({
    int page = 1,
    String? search,
    int? categoryId,
  }) async {
    try {
      final queryParameters = <String, dynamic>{'page': page};
      if (search?.trim().isNotEmpty ?? false) {
        queryParameters['search'] = search!.trim();
      }
      if (categoryId != null) {
        queryParameters['category'] = categoryId;
      }

      final response = await apiClient.dio.get(
        ApiConstants.merchantProducts,
        queryParameters: queryParameters,
      );

      return ProductListResponse.fromJson(Map<String, dynamic>.from(response.data));
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load products');
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<List<CategoryModel>> fetchCategories() async {
    try {
      final response = await apiClient.dio.get(
        ApiConstants.merchantCategories,
        queryParameters: {'page': 1},
      );
      final rawData = response.data['data'];
      final List<dynamic> data = (rawData is Map<String, dynamic>)
          ? (rawData['data'] as List<dynamic>? ?? [])
          : (rawData as List<dynamic>? ?? []);
      return data
          .map((item) => CategoryModel.fromJson(Map<String, dynamic>.from(item)))
          .toList();
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load categories');
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<ProductModel> createProduct({
    required Map<String, dynamic> payload,
    XFile? imageFile,
  }) async {
    try {
      final response = await apiClient.dio.post(
        ApiConstants.merchantProducts,
        data: await _buildFormData(payload: payload, imageFile: imageFile),
      );
      return ProductModel.fromJson(Map<String, dynamic>.from(response.data['data']));
    } on DioException catch (e) {
      throw Exception(_messageFromError(e, 'Failed to create product'));
    }
  }

  Future<ProductModel> updateProduct({
    required int id,
    required Map<String, dynamic> payload,
    XFile? imageFile,
  }) async {
    try {
      final formData = await _buildFormData(payload: payload, imageFile: imageFile);
      formData.fields.add(const MapEntry('_method', 'PUT'));

      final response = await apiClient.dio.post(
        '${ApiConstants.merchantProducts}/$id',
        data: formData,
      );
      return ProductModel.fromJson(Map<String, dynamic>.from(response.data['data']));
    } on DioException catch (e) {
      throw Exception(_messageFromError(e, 'Failed to update product'));
    }
  }

  Future<void> deleteProduct(int id) async {
    try {
      await apiClient.dio.delete('${ApiConstants.merchantProducts}/$id');
    } on DioException catch (e) {
      throw Exception(_messageFromError(e, 'Failed to delete product'));
    }
  }

  Future<ProductModel> toggleAvailability(int id) async {
    try {
      final response = await apiClient.dio.patch('${ApiConstants.merchantProducts}/$id/toggle');
      return ProductModel.fromJson(Map<String, dynamic>.from(response.data['data']));
    } on DioException catch (e) {
      throw Exception(_messageFromError(e, 'Failed to toggle status'));
    }
  }

  Future<FormData> _buildFormData({
    required Map<String, dynamic> payload,
    XFile? imageFile,
  }) async {
    final map = <String, dynamic>{
      'name': payload['name'],
      'description': payload['description'] ?? '',
      'price': payload['price'],
      'quantity': payload['quantity'],
      'is_available': payload['is_available'] == true ? '1' : '0',
      'is_featured': payload['is_featured'] == true ? '1' : '0',
      'track_stock': payload['track_stock'] == true ? '1' : '0',
      if (payload['category_id'] != null) 'category_id': payload['category_id'],
    };

    if (imageFile != null) {
      map['image'] = MultipartFile.fromBytes(
        await imageFile.readAsBytes(),
        filename: imageFile.name,
      );
    }

    return FormData.fromMap(map);
  }

  String _messageFromError(DioException e, String fallback) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response?.data;
      if (data is Map<String, dynamic>) {
        if (data['errors'] is Map<String, dynamic>) {
          final firstError = (data['errors'] as Map<String, dynamic>).values.firstOrNull;
          if (firstError is List && firstError.isNotEmpty) {
            return firstError.first.toString();
          }
        }
        return data['message']?.toString() ?? fallback;
      }
    }
    return 'Failed to connect to the server';
  }
}
