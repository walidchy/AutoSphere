import 'package:dio/dio.dart';

import '../../core/constants/api_constants.dart';
import '../models/dashboard_model.dart';
import '../models/merchant_report_model.dart';
import '../services/api_client.dart';

class DashboardRepository {
  final ApiClient apiClient;

  DashboardRepository(this.apiClient);

  Future<DashboardModel> fetchDashboard() async {
    try {
      final response = await apiClient.dio.get(ApiConstants.merchantDashboard);
      return DashboardModel.fromJson(Map<String, dynamic>.from(response.data['data']));
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load dashboard');
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<MerchantReportModel> fetchReport({
    required String from,
    required String to,
  }) async {
    try {
      final response = await apiClient.dio.get(
        ApiConstants.merchantReports,
        queryParameters: {'from': from, 'to': to},
      );
      return MerchantReportModel.fromJson(
        Map<String, dynamic>.from(response.data['data']),
      );
    } on DioException catch (e) {
      if (e.response != null && e.response?.data != null) {
        throw Exception(e.response?.data['message'] ?? 'Failed to load reports');
      }
      throw Exception('Failed to connect to the server');
    }
  }
}
