import '../../core/utils/media_url.dart';

class UserModel {
  final int id;
  final String name;
  final String email;
  final String? phone;
  final String? avatar;
  final String role;
  final String? storeName;
  final String? storeSlug;
  final Map<String, dynamic>? storeStatus;

  UserModel({
    required this.id,
    required this.name,
    required this.email,
    this.phone,
    this.avatar,
    required this.role,
    this.storeName,
    this.storeSlug,
    this.storeStatus,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) {
    return UserModel(
      id: json['id'],
      name: json['name']?.toString() ?? '',
      email: json['email']?.toString() ?? '',
      phone: json['phone']?.toString(),
      avatar: normalizeMediaUrl(json['avatar']?.toString()),
      role: json['role']?.toString() ?? 'customer',
      storeName: json['store_name']?.toString(),
      storeSlug: json['store_slug']?.toString(),
      storeStatus: json['store_status'] as Map<String, dynamic>?,
    );
  }

  UserModel copyWith({
    int? id,
    String? name,
    String? email,
    String? phone,
    String? avatar,
    String? role,
    String? storeName,
    String? storeSlug,
    Map<String, dynamic>? storeStatus,
  }) {
    return UserModel(
      id: id ?? this.id,
      name: name ?? this.name,
      email: email ?? this.email,
      phone: phone ?? this.phone,
      avatar: avatar ?? this.avatar,
      role: role ?? this.role,
      storeName: storeName ?? this.storeName,
      storeSlug: storeSlug ?? this.storeSlug,
      storeStatus: storeStatus ?? this.storeStatus,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'email': email,
      'phone': phone,
      'avatar': avatar,
      'role': role,
      'store_name': storeName,
      'store_slug': storeSlug,
      'store_status': storeStatus,
    };
  }
}
