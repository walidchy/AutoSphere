import 'package:dio/dio.dart';

import '../../core/constants/api_constants.dart';
import '../models/order_list_response.dart';
import '../models/order_model.dart';
import '../services/api_client.dart';

class OrderRepository {
  final ApiClient apiClient;

  OrderRepository(this.apiClient);

  Future<OrderListResponse> fetchOrders({
    String? status,
    int page = 1,
    String? date,
  }) async {
    try {
      final queryParams = <String, dynamic>{'page': page};
      if (status != null && status.isNotEmpty && status != 'all') {
        queryParams['status'] = status.toLowerCase();
      }
      if (date != null && date.isNotEmpty) {
        queryParams['date'] = date;
      }

      final response = await apiClient.dio.get(
        ApiConstants.merchantOrders,
        queryParameters: queryParams,
      );

      return OrderListResponse.fromJson(Map<String, dynamic>.from(response.data));
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load orders');
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<OrderModel> fetchOrderDetail(int id) async {
    try {
      final response = await apiClient.dio.get('${ApiConstants.merchantOrders}/$id');
      return OrderModel.fromJson(Map<String, dynamic>.from(response.data['data']));
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load order details');
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<void> updateStatus(int id, String status) async {
    try {
      await apiClient.dio.patch(
        '${ApiConstants.merchantOrders}/$id/status',
        data: {'status': status.toLowerCase()},
      );
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to update status');
      }
      throw Exception('Failed to connect to the server');
    }
  }
}
