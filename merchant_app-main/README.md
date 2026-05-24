# 📱 Canzi Merchant Mobile Companion App

Welcome to the **Canzi Merchant Mobile App**, the ultimate companion application designed specifically for merchants operating on the Canzi Ecommerce SaaS platform. Built using **Flutter**, this application provides a highly responsive, premium, and state-of-the-art mobile experience, allowing merchants to monitor sales metrics, manage store inventories, edit product parameters, process live orders, and configure settings directly from iOS or Android devices.

The application leverages **Clean Architecture** patterns coupled with the **Provider** state management pattern to guarantee robust performance, testability, and fluid animations.

---

## 🎨 Premium UI/UX & Glassmorphism Design
The mobile app features a state-of-the-art visual architecture:
*   **Glassmorphism Bottom Navigation**: Features a blur-filter (`BackdropFilter` with `sigmaX: 18, sigmaY: 18`) and smooth micro-animations (`AnimatedScale`, `AnimatedSlide`, `AnimatedOpacity`, `AnimatedContainer`) that dynamically morph as you navigate.
*   **Vibrant Color Palette**: Designed with sleek deep dark elements, modern slate backdrops, and gradient card systems.
*   **Premium Typography**: Driven by **Google Fonts** (`Outfit` / `Inter`) to yield a high-end feel.
*   **Micro-interactions**: Ripple touches, list entry scale transitions, and real-time analytical data refreshes.

---

## ⚙️ Tech Stack & Key Dependencies

```mermaid
graph TD
    UI[Presentation Layer<br>Screens, Theme, Widgets]
    PROV[Domain Layer<br>ChangeNotifier Providers]
    REP[Data Layer<br>Repositories & API Client]
    STOR[Local Storage<br>Secure Storage & Shared Preferences]
    API[Canzi Laravel API Backend]

    UI -->|Read / Listen| PROV
    PROV -->|Invoke Operations| REP
    REP -->|Fetch / Write| API
    REP -->|Load / Save Token| STOR
```

*   **Framework**: **Flutter 3.x**
*   **State Management**: **Provider (v6.1.5)** (clean, reactive state listening)
*   **Networking Engine**: **Dio (v5.9.2)** (configured with global interceptors for request/response headers, timeouts, and logging in debug mode)
*   **Secured Data Store**: **Flutter Secure Storage (v10.2.0)** (storing sensitive personal access tokens securely using keychain/keystore services)
*   **Local Preferences**: **Shared Preferences (v2.5.5)** (saving settings, dark mode preferences, or light state caches)
*   **Visual Data Charts**: **FL Chart (v0.69.0)** (animating sales, revenue trends, and orders inside the analytics views)
*   **Image Handling**: **Cached Network Image (v3.4.1)** (smooth, multi-threaded image caching and loading) & **Image Picker (v1.1.2)** (camera and gallery picker for product and logo uploads)

---

## 📂 Architecture Walkthrough
The app adheres to clean division of concerns under the `lib/` directory:

```text
lib/
├── core/
│   ├── constants/            # API endpoints (api_constants.dart) and visual theme definitions
│   └── utils/                # Cryptographic, secure storage helper operations
│
├── data/
│   ├── models/               # Data Transfer Objects (DTOs) for JSON parsing (User, Store, Product, Order)
│   ├── repositories/         # Decoupled Repository interfaces that map API calls to models
│   └── services/             # Low-level HTTP ApiClient utilizing Dio
│
├── domain/
│   └── providers/            # State managers (AuthProvider, DashboardProvider, ProductProvider, OrderProvider)
│
└── presentation/
    ├── theme/                # Custom Color Palettes and typography styling
    ├── widgets/              # Reusable customized Modern UI elements (ModernCard, ModernButton, GlassmorphicBar)
    └── screens/              # View layer screens
        ├── auth/             # Login, Forgot Password, and Setup Wizards
        ├── dashboard/        # Main overview dashboard, quick statistics, and system alerts
        ├── analytics/        # Comprehensive charts and report breakdowns
        ├── products/         # Product CRUD, category mappings, and stock alterations
        ├── orders/           # Live order tracking list, detail views, and status management
        └── profile/          # Settings panel, profile modifications, and security updates
```

---

## 🚀 Setup & Local Installation

### 1. Prerequisites
Ensure you have the following installed on your machine:
*   [Flutter SDK](https://docs.flutter.dev/get-started/install) (version 3.16.x or newer)
*   [Android Studio](https://developer.android.com/studio) (for Android Emulators / SDKs) or [Xcode](https://developer.apple.com/xcode/) (for iOS simulator; macOS only)
*   An active instance of the **Canzi Laravel API Backend** running on your local network.

### 2. Quickstart Commands
Navigate to the `merchant_app-main` directory and run:

```bash
# 1. Fetch all package dependencies
flutter pub get

# 2. Run Flutter Doctor to ensure the environment is healthy
flutter doctor

# 3. List connected devices (Physical / Emulators)
flutter devices

# 4. Launch the application
flutter run
```

---

## 🌐 Configuring API Base URL

By default, the application is set up with standard emulator networking mappings:
*   **Android Emulators**: Will route to `http://10.0.2.2:8000/api` (standard loopback mapping).
*   **iOS Simulators / Web**: Will route to `http://127.0.0.1:8000/api`.

### Customizing the API Endpoint (Crucial for Physical Devices)
If you are running the application on a **physical mobile device**, your phone cannot see `localhost` or `10.0.2.2`. It must point to your machine's local IP address (e.g., `192.168.1.100`).

You can override the base endpoint dynamically during runtime without editing code:

```bash
flutter run --dart-define=API_BASE_URL=http://YOUR_LOCAL_IP:8000/api
```

For instance:
```bash
flutter run --dart-define=API_BASE_URL=http://192.168.1.50:8000/api
```

---

## 📦 Key Screens & Workflows

### 1. Authentication (`/auth/login`)
*   Secured login leveraging Laravel Sanctum mobile tokens.
*   Upon successful auth, the bearer token is saved to the device's Keychain/Keystore via `flutter_secure_storage`.
*   Auto-login capability by checking for active tokens on startup.

### 2. Analytics Dashboard (`/dashboard`)
*   Aggregated reports: Net sales, overall order volumes, pending requests, and top-performing products.
*   Reactive Line & Bar charts powered by `FL Chart` representing revenue growth patterns.

### 3. Inventory Operations (`/products`)
*   Full Product CRUD: Create new items, specify descriptions, adjust prices, assign categories, and update stock counts.
*   Quick toggle switch to make products visible or hidden instantly on the storefront.
*   Image uploads directly from the phone camera or photo gallery via `ImagePicker`.

### 4. Order Management & Deliveries (`/orders`)
*   Interactive list categorized by order stages (`pending`, `processing`, `completed`, `cancelled`).
*   **Fulfillment Control**: Accept pending orders or update status.
*   **Sandbox Delivery Integration**: Initiates quotes, views delivery carrier status, and displays live tracking maps.
