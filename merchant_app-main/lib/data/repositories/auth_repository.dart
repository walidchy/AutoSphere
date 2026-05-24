import 'package:dio/dio.dart';

import '../../core/constants/api_constants.dart';
import '../../core/utils/secure_storage.dart';
import '../models/user_model.dart';
import '../services/api_client.dart';

class AuthRepository {
  final ApiClient apiClient;

  AuthRepository(this.apiClient);

  Future<UserModel> login(String email, String password) async {
    try {
      final response = await apiClient.dio.post(
        ApiConstants.login,
        data: {
          'email': email,
          'password': password,
          'device_name': 'merchant-mobile',
        },
      );

      final data = response.data;
      final token = data['token']?.toString();
      if (token == null || token.isEmpty) {
        throw Exception('Login succeeded but no token was returned.');
      }

      await SecureStorage.saveToken(token);

      return UserModel.fromJson(Map<String, dynamic>.from(data['data']));
    } on DioException catch (e) {
      throw Exception(_messageFromError(e, 'Login failed'));
    }
  }

  Future<UserModel> fetchMe() async {
    try {
      final response = await apiClient.dio.get(ApiConstants.me);
      return UserModel.fromJson(
        Map<String, dynamic>.from(response.data['data']),
      );
    } catch (e) {
      await SecureStorage.deleteToken();
      throw Exception('Failed to fetch user data');
    }
  }

  Future<UserModel> updateProfile({
    required String name,
    required String email,
    String? phone,
  }) async {
    try {
      final response = await apiClient.dio.put(
        ApiConstants.profile,
        data: {'name': name, 'email': email, 'phone': phone},
      );

      return UserModel.fromJson(
        Map<String, dynamic>.from(response.data['data']),
      );
    } on DioException catch (e) {
      if (e.response?.data is Map<String, dynamic>) {
        final data = e.response!.data as Map<String, dynamic>;
        if (data['errors'] is Map<String, dynamic>) {
          final firstError =
              (data['errors'] as Map<String, dynamic>).values.firstOrNull;
          if (firstError is List && firstError.isNotEmpty) {
            throw Exception(firstError.first.toString());
          }
        }
        throw Exception(
          data['message']?.toString() ?? 'Failed to update profile',
        );
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<void> updatePassword({
    required String currentPassword,
    required String newPassword,
    required String newPasswordConfirmation,
  }) async {
    try {
      await apiClient.dio.put(
        ApiConstants.password,
        data: {
          'current_password': currentPassword,
          'new_password': newPassword,
          'new_password_confirmation': newPasswordConfirmation,
        },
      );
    } on DioException catch (e) {
      if (e.response?.data is Map<String, dynamic>) {
        final data = e.response!.data as Map<String, dynamic>;
        if (data['errors'] is Map<String, dynamic>) {
          final firstError =
              (data['errors'] as Map<String, dynamic>).values.firstOrNull;
          if (firstError is List && firstError.isNotEmpty) {
            throw Exception(firstError.first.toString());
          }
        }
        throw Exception(
          data['message']?.toString() ?? 'Failed to update password',
        );
      }
      throw Exception('Failed to connect to the server');
    }
  }

  Future<void> logout() async {
    try {
      await apiClient.dio.post(ApiConstants.logout);
    } catch (_) {
      // Ignore errors on logout
    } finally {
      await SecureStorage.deleteToken();
    }
  }

  String _messageFromError(DioException e, String fallback) {
    final data = e.response?.data;
    if (data is Map<String, dynamic>) {
      if (data['errors'] is Map<String, dynamic>) {
        final firstError =
            (data['errors'] as Map<String, dynamic>).values.firstOrNull;
        if (firstError is List && firstError.isNotEmpty) {
          return firstError.first.toString();
        }
      }

      return data['message']?.toString() ?? fallback;
    }

    return e.response == null ? 'Failed to connect to the server' : fallback;
  }
}
