<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\Auth\VendorServiceController;
use App\Http\Controllers\Api\Location\CountryController;
use App\Http\Controllers\Api\Location\CityController;
use App\Http\Controllers\Api\Emergency\EmergencyController;
use App\Http\Controllers\Api\QR\UserQrController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Api\UserNotificationController;
use App\Http\Controllers\Api\Group\GroupController;
use App\Http\Controllers\Api\BagTypeController;
use App\Http\Controllers\Api\TravelBagController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\PackingTipController;
use App\Http\Controllers\Api\AiSuggestionController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\GeminiController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\DigitalDirectory\CategoryController;
use App\Http\Controllers\Api\DigitalDirectory\CategoryAppController;
use App\Http\Controllers\Api\GeographicalGuide\GeographicalGuideController;
use App\Http\Controllers\Api\GeographicalGuide\GeographicalCategoryController;
use App\Http\Controllers\Api\GeographicalGuide\GeographicalSubCategoryController;
use App\Http\Middleware\SaveUserPreferredLanguage;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

// Authentication
Route::prefix('auth')
    ->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
        Route::post('/resend-otp', [AuthController::class, 'resendOtp']);
        Route::post('/login', [AuthController::class, 'login']);
        
        // Social Login (Google)
        Route::post('/login/google', [AuthController::class, 'loginWithGoogle']);
        Route::post('/register/google', [AuthController::class, 'registerWithGoogle']);
        
        // Social Login (Apple)
        Route::post('/login/apple', [AuthController::class, 'loginWithApple']);
        Route::post('/register/apple', [AuthController::class, 'registerWithApple']);
    });
//foeget passwoed and  Password Reset
Route::prefix('auth')
    ->group(function () {
        Route::post('forgot-password', [ForgotPasswordController::class, 'sendOtp']);
        Route::post('verify-reset-otp', [ForgotPasswordController::class, 'verifyOtp']);
        Route::post('reset-password', [ForgotPasswordController::class, 'resetPassword']);
        Route::post('resend-reset-otp', [ForgotPasswordController::class, 'resendOtp']);
    });
// Profile
Route::match(['PUT', 'POST'], 'auth/profile', [ProfileController::class, 'updateFcmToken'])
    ->middleware('auth:sanctum')
    ->withoutMiddleware(SaveUserPreferredLanguage::class);

Route::middleware('auth:sanctum')
    ->prefix('profile')
    ->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::delete('/delete-account', [ProfileController::class, 'deleteAccount']);
    });
//service types
Route::get('service-types', [VendorServiceController::class, 'indexServiceType']);


//vendor (authenticated endpoints)
Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('vendor-services')->group(function () {
        Route::get('/my-services', [VendorServiceController::class, 'index']);
        Route::get('/my-services/{id}', [VendorServiceController::class, 'show']);
        Route::post('/', [VendorServiceController::class, 'store']);
        Route::put('/{id}', [VendorServiceController::class, 'update']);
        Route::delete('/{id}', [VendorServiceController::class, 'destroy']);
        Route::post('/{id}/enable', [VendorServiceController::class, 'enable']);
        Route::delete('/{id}/forceDelete', [VendorServiceController::class, 'forceDelete']);
    });
});
//emergency
Route::get('/emergency', [EmergencyController::class, 'show']);

//vendor services (public endpoints - returns all approved services, uses Accept-Country header and service_type_id filter)
Route::prefix('vendor-services')->group(function () {
    Route::get('/', [VendorServiceController::class, 'getAllApproved']);
    Route::get('/{id}', [VendorServiceController::class, 'getOneApproved']);
});

Route::prefix('Location')->group(function () {
    Route::get('/countries', [CountryController::class, 'index']);
    Route::get('/countries/{id}', [CountryController::class, 'show']);
    Route::get('/cities', [CityController::class, 'index']);
    Route::get('/cities/{id}', [CityController::class, 'show']);
});


Route::get('/user/qr', [UserQrController::class, 'generate'])->middleware('auth:sanctum');


Route::middleware('auth:sanctum')->prefix('notifications')->group(function () {
    Route::post('/send-to-user', [NotificationController::class, 'sendToUser']);
    Route::post('/send-to-all', [NotificationController::class, 'sendToAll']);
    Route::post('/send-to-multiple', [NotificationController::class, 'sendToMultiple']);
});

Route::middleware('auth:sanctum')->prefix('user-notifications')->group(function () {
    Route::get('/', [UserNotificationController::class, 'index']);
    Route::get('/unread-count', [UserNotificationController::class, 'unreadCount']);
    Route::post('/read-all', [UserNotificationController::class, 'markAllAsRead']);
    Route::post('/{id}/read', [UserNotificationController::class, 'markAsRead'])->whereNumber('id');
    Route::delete('/', [UserNotificationController::class, 'destroyAll']);
    Route::delete('/{id}', [UserNotificationController::class, 'destroy'])->whereNumber('id');
});

Route::middleware('auth:sanctum')->prefix('groups')->group(function () {
    Route::get('/', [GroupController::class, 'index']);
    Route::post('/', [GroupController::class, 'store']);
    Route::post('/join', [GroupController::class, 'join']);
    Route::post('/locations', [GroupController::class, 'updateLocations']);
    Route::get('/{id}', [GroupController::class, 'show']);
    Route::put('/{id}', [GroupController::class, 'update']);
    Route::patch('/{id}/status', [GroupController::class, 'updateStatus']);
    Route::delete('/{id}', [GroupController::class, 'destroy']);
    Route::post('/{id}/leave', [GroupController::class, 'leave']);
    Route::get('/{id}/members', [GroupController::class, 'members']);
    Route::delete('/{groupId}/members/{userId}', [GroupController::class, 'removeMember']);
    Route::post('/{id}/members/{userId}/acknowledge-alert', [GroupController::class, 'acknowledgeAlert']);
    Route::post('/{id}/location', [GroupController::class, 'updateLocation']);
    Route::post('/{id}/sos', [GroupController::class, 'sendSos']);
    Route::post('/{groupId}/sos/{alertId}/resolve', [GroupController::class, 'resolveSos']);
});
Route::get('/groups/invite/{inviteCode}', [GroupController::class, 'inviteDetails']);

// Bag Types
Route::middleware('auth:sanctum')->prefix('bag-types')->group(function () {
    Route::get('/', [BagTypeController::class, 'index']);
    Route::get('/{id}', [BagTypeController::class, 'show']);
});

// Travel Bag Management
Route::middleware('auth:sanctum')->prefix('travel-bag')->group(function () {
    Route::get('/details', [TravelBagController::class, 'details']);
    Route::put('/max-weight', [TravelBagController::class, 'updateMaxWeight']);
    Route::post('/estimate-weight', [TravelBagController::class, 'estimateWeight']); // Estimate weight for custom item
    Route::post('/add-item', [TravelBagController::class, 'addItem']);
    Route::get('/items', [TravelBagController::class, 'getItems']);
    Route::put('/items/{item_id}/quantity', [TravelBagController::class, 'updateItemQuantity']);
    Route::delete('/items/{item_id}', [TravelBagController::class, 'removeItem']);
    Route::get('/reminder', [TravelBagController::class, 'getReminder']); // Get travel bag reminder
    Route::post('/travel-date', [TravelBagController::class, 'setTravelDate']); // Set travel date (new endpoint - يلغي التذكير اليومي ويبعت فقط لو الشنطة ready)
    Route::post('/reminder', [TravelBagController::class, 'setReminder']); // Set travel bag reminder (old endpoint)
    
    // AI-Powered Smart Packing
    Route::get('/ai/categories', [TravelBagController::class, 'getAICategories']); // Get AI-generated packing categories
    Route::get('/ai/suggest-items', [TravelBagController::class, 'getAISuggestedItems']); // Get AI-suggested items for a category
    Route::post('/ai/add-item', [TravelBagController::class, 'addAIItem']); // Add AI-suggested item to bag
});

// Item Management (Bag Items)
Route::middleware('auth:sanctum')->prefix('items')->group(function () {
    Route::get('/categories', [ItemController::class, 'categories']);
    Route::get('/', [ItemController::class, 'index']); // ?category_id={id}
    // Route::get('/{id}', [ItemController::class, 'show']);
});

// Reminder Management
Route::middleware('auth:sanctum')->prefix('reminders')->group(function () {
    Route::get('/', [ReminderController::class, 'index']);
    Route::post('/', [ReminderController::class, 'store']);
    Route::get('/{id}', [ReminderController::class, 'show']);
    Route::put('/{id}', [ReminderController::class, 'update']);
    Route::delete('/{id}', [ReminderController::class, 'destroy']);
});

// Packing Tips
Route::middleware('auth:sanctum')->prefix('packing-tips')->group(function () {
    Route::get('/', [PackingTipController::class, 'index']);
});

// AI Suggestions
Route::middleware('auth:sanctum')->prefix('ai')->group(function () {
    Route::get('/suggestions', [AiSuggestionController::class, 'suggestions']);
    Route::post('/suggestions/add-item', [AiSuggestionController::class, 'addSuggestedItem']);
});

// Banners
Route::get('/banners', [BannerController::class, 'index']);

// Gemini AI Search
Route::middleware('auth:sanctum')->prefix('gemini')->group(function () {
    Route::post('/search', [GeminiController::class, 'search']);
    Route::post('/query', [GeminiController::class, 'query']);
});

// Gemini Events (Public - No authentication required)
Route::prefix('gemini')->group(function () {
    Route::get('/events', [GeminiController::class, 'events']);
    Route::post('/events', [GeminiController::class, 'events']);
});

// Currency Exchange (Public - No authentication required)
Route::prefix('currency')->group(function () {
    Route::post('/convert', [CurrencyController::class, 'convert']);
    Route::get('/latest', [CurrencyController::class, 'latest']);
    Route::get('/currencies', [CurrencyController::class, 'currencies']);
    Route::get('/historical', [CurrencyController::class, 'historical']);
});

Route::prefix('categories')->group(function () {
    Route::get('/', [CategoryController::class, 'index']);
    Route::get('/{id}', [CategoryController::class, 'show']);
});


// Digital Directory (Public - No authentication required)
Route::prefix('digital-directory')->group(function () {
    // Category Apps - uses Accept-Language and Accept-Country headers, requires category_id filter
    Route::get('/category-apps', [CategoryAppController::class, 'index']);
    Route::get('/category-apps/{id}', [CategoryAppController::class, 'show']);
});

// Geographical Guide
Route::prefix('geographical-guides')->group(function () {
    Route::get('/', [GeographicalGuideController::class, 'index']); // Public endpoint with filters
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/', [GeographicalGuideController::class, 'store']);
        Route::get('/my-services', [GeographicalGuideController::class, 'myServices']); // Get all user's own guides
        Route::get('/my-services/{id}', [GeographicalGuideController::class, 'showMyService']); // Alias - MUST be before /{id}
        Route::put('/{id}', [GeographicalGuideController::class, 'update']); // Update guide
        Route::delete('/{id}', [GeographicalGuideController::class, 'destroy']); // Delete guide
    });
    Route::get('/{id}', [GeographicalGuideController::class, 'show']); // Public endpoint - get single guide (for viewing details) - MUST be after /my-services
});

// Geographical Categories
Route::prefix('geographical-categories')->group(function () {
    Route::get('/', [GeographicalCategoryController::class, 'index']); // Public endpoint
    Route::get('/{id}', [GeographicalCategoryController::class, 'show']); // Public endpoint
});

// Geographical Sub-Categories
Route::prefix('geographical-sub-categories')->group(function () {
    Route::get('/', [GeographicalSubCategoryController::class, 'index']); // Public endpoint, optional ?geographical_category_id={id}
    Route::get('/{id}', [GeographicalSubCategoryController::class, 'show']); // Public endpoint
});

// Item Categories (Public - for Smart Bags)
Route::prefix('item-categories')->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\ItemCategoryController::class, 'index']); // Get all categories
    Route::get('/{id}', [\App\Http\Controllers\Api\ItemCategoryController::class, 'show']); // Get single category
});

// Smart Packing Assistant (Bags with AI Analysis)
Route::middleware('auth:sanctum')->prefix('smart-bags')->group(function () {
    // Bag CRUD
    Route::get('/', [\App\Http\Controllers\Api\BagController::class, 'index']); // Get all user bags
    Route::post('/', [\App\Http\Controllers\Api\BagController::class, 'store']); // Create new bag
    Route::get('/{bagId}', [\App\Http\Controllers\Api\BagController::class, 'show']); // Get bag details
    Route::put('/{bagId}', [\App\Http\Controllers\Api\BagController::class, 'update']); // Update bag
    Route::delete('/{bagId}', [\App\Http\Controllers\Api\BagController::class, 'destroy']); // Delete bag
    
    // Bag Items Management
    Route::post('/{bagId}/items', [\App\Http\Controllers\Api\BagController::class, 'addItem']); // Add item to bag
    Route::put('/{bagId}/items/{itemId}', [\App\Http\Controllers\Api\BagController::class, 'updateItem']); // Update item
    Route::delete('/{bagId}/items/{itemId}', [\App\Http\Controllers\Api\BagController::class, 'deleteItem']); // Delete item
    Route::post('/{bagId}/items/{itemId}/toggle-packed', [\App\Http\Controllers\Api\BagController::class, 'toggleItemPacked']); // Toggle packed status
    
    // AI-Powered Smart Packing
    Route::get('/ai/categories', [\App\Http\Controllers\Api\BagController::class, 'getAICategories']); // Get AI-generated packing categories
    Route::get('/ai/suggest-items', [\App\Http\Controllers\Api\BagController::class, 'getAISuggestedItems']); // Get AI-suggested items for a category
    Route::post('/{bagId}/ai/add-item', [\App\Http\Controllers\Api\BagController::class, 'addAIItem']); // Add AI-suggested item to bag
    
    // AI Analysis
    Route::post('/{bagId}/analyze', [\App\Http\Controllers\Api\BagAnalysisController::class, 'analyze']); // Analyze bag with AI
    Route::get('/{bagId}/analysis/latest', [\App\Http\Controllers\Api\BagAnalysisController::class, 'latest']); // Get latest analysis
    Route::get('/{bagId}/analysis/history', [\App\Http\Controllers\Api\BagAnalysisController::class, 'history']); // Get analysis history
    Route::get('/{bagId}/smart-alert', [\App\Http\Controllers\Api\BagAnalysisController::class, 'smartAlert']); // Get smart alert
});

