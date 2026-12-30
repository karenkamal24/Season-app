<?php

namespace App\Helpers;

class LangHelper
{
    public static function msg(string $key): string
    {
        $locale = app()->getLocale();

        $messages = [


            'otp_sent' => [
                'en' => 'OTP sent successfully to your email.',
                'ar' => 'تم إرسال رمز التحقق إلى بريدك الإلكتروني بنجاح.'
            ],
            'otp_resent' => [
                'en' => 'A new OTP has been sent to your email.',
                'ar' => 'تم إرسال رمز تحقق جديد إلى بريدك الإلكتروني.'
            ],
            'otp_required' => [
                'en' => 'OTP is required.',
                'ar' => 'رمز التحقق مطلوب.'
            ],
            'otp_digits' => [
                'en' => 'OTP must be exactly 4 digits.',
                'ar' => 'يجب أن يتكون رمز التحقق من 4 أرقام بالضبط.'
            ],
            'otp_not_generated' => [
                'en' => 'OTP not generated.',
                'ar' => 'لم يتم إنشاء رمز التحقق بعد.'
            ],
            'otp_expired' => [
                'en' => 'OTP expired.',
                'ar' => 'انتهت صلاحية رمز التحقق.'
            ],
            'otp_invalid' => [
                'en' => 'Invalid OTP.',
                'ar' => 'رمز التحقق غير صحيح.'
            ],
            'otp_not_verified_yet' => [
                'en' => 'OTP not verified yet.',
                'ar' => 'لم يتم التحقق من رمز التحقق بعد.'
            ],
            'verify_success' => [
                'en' => 'Email verified successfully.',
                'ar' => 'تم التحقق من البريد الإلكتروني بنجاح.'
            ],


            'login_success' => [
                'en' => 'Login successful.',
                'ar' => 'تم تسجيل الدخول بنجاح.'
            ],
            'register_success' => [
                'en' => 'Registration completed successfully.',
                'ar' => 'تم التسجيل بنجاح.'
            ],
            'invalid_credentials' => [
                'en' => 'Invalid email or password.',
                'ar' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.'
            ],
            'not_verified' => [
                'en' => 'Your email is not verified. Please verify your account first.',
                'ar' => 'لم يتم تفعيل بريدك الإلكتروني بعد. يرجى تفعيله أولاً.'
            ],


            'forgot_otp_sent' => [
                'en' => 'OTP sent to your email.',
                'ar' => 'تم إرسال رمز التحقق إلى بريدك الإلكتروني.'
            ],
            'forgot_otp_verified' => [
                'en' => 'OTP verified successfully.',
                'ar' => 'تم التحقق من رمز التحقق بنجاح.'
            ],
            'password_reset' => [
                'en' => 'Password reset successfully.',
                'ar' => 'تم إعادة تعيين كلمة المرور بنجاح.'
            ],
            'forgot_otp_resent' => [
                'en' => 'A new OTP has been sent to your email.',
                'ar' => 'تم إرسال رمز تحقق جديد إلى بريدك الإلكتروني.'
            ],


            'profile_retrieved' => [
                'en' => 'Profile retrieved successfully.',
                'ar' => 'تم جلب الملف الشخصي بنجاح.'
            ],
            'profile_updated' => [
                'en' => 'Profile updated successfully.',
                'ar' => 'تم تحديث الملف الشخصي بنجاح.'
            ],
            'birth_date_invalid' => [
                'en' => 'Please enter a valid date.',
                'ar' => 'يرجى إدخال تاريخ صالح.'
            ],
            'gender_invalid' => [
                'en' => 'Gender must be either male or female.',
                'ar' => 'يجب أن يكون الجنس إما ذكرًا أو أنثى.'
            ],
            'photo_invalid_format' => [
                'en' => 'The file must be an image (jpeg, png, jpg).',
                'ar' => 'يجب أن يكون الملف صورة بصيغة (jpeg, png, jpg).'
            ],


            'vendor_services_retrieved' => [
                'en' => 'Vendor services retrieved successfully.',
                'ar' => 'تم جلب خدمات البائع بنجاح.'
            ],
            'vendor_service_details' => [
                'en' => 'Vendor service details retrieved successfully.',
                'ar' => 'تم جلب تفاصيل خدمة البائع بنجاح.'
            ],
            'vendor_service_created' => [
                'en' => 'Vendor service created successfully and is pending admin approval.',
                'ar' => 'تم إنشاء خدمة البائع بنجاح وهي بانتظار موافقة الإدارة.'
            ],
            'vendor_service_updated' => [
                'en' => 'Vendor service updated successfully and is pending admin approval.',
                'ar' => 'تم تحديث خدمة البائع بنجاح وهي بانتظار موافقة الإدارة.'
            ],
            'vendor_service_disabled' => [
                'en' => 'Vendor service disabled successfully.',
                'ar' => 'تم تعطيل خدمة البائع بنجاح.'
            ],
            'vendor_service_enabled' => [
                'en' => 'Vendor service enabled successfully and is pending admin approval.',
                'ar' => 'تم تفعيل خدمة البائع بنجاح وهي بانتظار موافقة الإدارة.'
            ],
            'vendor_service_already_active' => [
                'en' => 'This service is already active.',
                'ar' => 'هذه الخدمة مفعلة بالفعل.'
            ],
            'vendor_service_deleted_permanently' => [
                'en' => 'Vendor service deleted permanently.',
                'ar' => 'تم حذف خدمة البائع نهائياً.'
            ],
            'vendor_service_not_found' => [
                'en' => 'Vendor service not found.',
                'ar' => 'لم يتم العثور على خدمة البائع.'
            ],
            'vendor_service_limit_reached' => [
                'en' => 'You have reached the maximum number of vendor services allowed.',
                'ar' => 'لقد وصلت إلى الحد الأقصى المسموح به من خدمات البائع.'
            ],
            'vendor_service_cannot_delete' => [
                'en' => 'This service cannot be deleted.',
                'ar' => 'لا يمكن حذف هذه الخدمة.'
            ],
            'service_types_retrieved' => [
                'en' => 'Service types retrieved successfully.',
                'ar' => 'تم جلب أنواع الخدمات بنجاح.'
            ],

            'emergency_missing_header' => [
                'en' => 'Missing Accept-Country header.',
                'ar' => 'رأس Accept-Country مفقود.'
            ],
            'emergency_not_found' => [
                'en' => 'Emergency numbers not found for this country.',
                'ar' => 'لم يتم العثور على أرقام الطوارئ لهذا البلد.'
            ],
            'emergency_fetched' => [
                'en' => 'Emergency numbers fetched successfully.',
                'ar' => 'تم جلب أرقام الطوارئ بنجاح.'
            ],

            'countries_fetched' => [
                'en' => 'Countries fetched successfully.',
                'ar' => 'تم جلب الدول بنجاح.'
            ],
            'country_fetched' => [
                'en' => 'Country fetched successfully.',
                'ar' => 'تم جلب الدولة بنجاح.'
            ],
            'country_not_found' => [
                'en' => 'Country not found.',
                'ar' => 'لم يتم العثور على الدولة.'
            ],
            'cities_fetched' => [
                'en' => 'Cities fetched successfully.',
                'ar' => 'تم جلب المدن بنجاح.'
            ],
            'city_fetched' => [
                'en' => 'City fetched successfully.',
                'ar' => 'تم جلب المدينة بنجاح.'
            ],
            'city_not_found' => [
                'en' => 'City not found.',
                'ar' => 'لم يتم العثور على المدينة.'
            ],


            'email_required' => [
                'en' => 'Email is required.',
                'ar' => 'البريد الإلكتروني مطلوب.'
            ],
            'email_invalid' => [
                'en' => 'Please enter a valid email address.',
                'ar' => 'يرجى إدخال بريد إلكتروني صالح.'
            ],
            'email_registered' => [
                'en' => 'This email is already taken.',
                'ar' => 'هذا البريد الإلكتروني مستخدم بالفعل.'
            ],
            'email_not_found' => [
                'en' => 'Email not found.',
                'ar' => 'البريد الإلكتروني غير موجود.'
            ],
            'phone_invalid' => [
                'en' => 'Please enter a valid international phone number.',
                'ar' => 'يرجى إدخال رقم هاتف دولي صالح.'
            ],
            'phone_regex' => [
                'en' => 'Phone number must start with + and include country code.',
                'ar' => 'يجب أن يبدأ رقم الهاتف بـ + ويتضمن رمز الدولة.'
            ],
            'phone_unique' => [
                'en' => 'This phone number is already registered.',
                'ar' => 'رقم الهاتف مسجل بالفعل.'
            ],


            'password_regex_invalid' => [
                'en' => 'Password must include uppercase, lowercase, number, and special character.',
                'ar' => 'يجب أن تحتوي كلمة المرور على أحرف كبيرة وصغيرة وأرقام ورموز خاصة.'
            ],
            'password_confirm_mismatch' => [
                'en' => 'Password confirmation does not match.',
                'ar' => 'تأكيد كلمة المرور غير متطابق.'
            ],


            'first_name_required' => [
                'en' => 'First name is required.',
                'ar' => 'الاسم الأول مطلوب.'
            ],
            'last_name_required' => [
                'en' => 'Last name is required.',
                'ar' => 'اسم العائلة مطلوب.'
            ],
            'first_name_regex' => [
                'en' => 'First name must contain only letters.',
                'ar' => 'يجب أن يحتوي الاسم الأول على أحرف فقط.'
            ],
            'last_name_regex' => [
                'en' => 'Last name must contain only letters.',
                'ar' => 'يجب أن يحتوي اسم العائلة على أحرف فقط.'
            ],
            'user_id_required' => [
                'en' => 'User ID is required.',
                'ar' => 'مُعرّف المستخدم مطلوب.'
            ],
            'user_id_integer' => [
                'en' => 'User ID must be an integer.',
                'ar' => 'يجب أن يكون مُعرّف المستخدم رقمًا صحيحًا.'
            ],
            'user_id_not_found' => [
                'en' => 'User not found.',
                'ar' => 'لم يتم العثور على المستخدم.'
            ],
            'validation_failed' => [
                'en' => 'Validation failed.',
                'ar' => 'فشل التحقق من البيانات.'
            ],

            'qr_generated_successfully' => [
                'en' => 'QR code generated successfully.',
                'ar' => 'تم إنشاء رمز الاستجابة السريعة (QR) بنجاح.'
            ],
            'qr_generation_failed' => [
                'en' => 'Failed to generate QR code.',
                'ar' => 'فشل إنشاء رمز الاستجابة السريعة (QR).'
            ],

            // Groups System Messages
            'groups_fetched' => [
                'en' => 'Groups retrieved successfully.',
                'ar' => 'تم جلب المجموعات بنجاح.'
            ],
            'groups_fetch_failed' => [
                'en' => 'Failed to retrieve groups.',
                'ar' => 'فشل جلب المجموعات.'
            ],
            'group_created' => [
                'en' => 'Group created successfully.',
                'ar' => 'تم إنشاء المجموعة بنجاح.'
            ],
            'group_create_failed' => [
                'en' => 'Failed to create group.',
                'ar' => 'فشل إنشاء المجموعة.'
            ],
            'group_fetched' => [
                'en' => 'Group details retrieved successfully.',
                'ar' => 'تم جلب بيانات المجموعة بنجاح.'
            ],
            'group_fetch_failed' => [
                'en' => 'Failed to retrieve group details.',
                'ar' => 'فشل جلب بيانات المجموعة.'
            ],
            'group_updated' => [
                'en' => 'Group updated successfully.',
                'ar' => 'تم تحديث المجموعة بنجاح.'
            ],
            'group_update_failed' => [
                'en' => 'Failed to update group.',
                'ar' => 'فشل تحديث المجموعة.'
            ],
            'group_deleted' => [
                'en' => 'Group deleted successfully.',
                'ar' => 'تم حذف المجموعة بنجاح.'
            ],
            'group_delete_failed' => [
                'en' => 'Failed to delete group.',
                'ar' => 'فشل حذف المجموعة.'
            ],
            'group_not_found' => [
                'en' => 'Group not found.',
                'ar' => 'المجموعة غير موجودة.'
            ],
            'group_not_member' => [
                'en' => 'You are not a member of this group.',
                'ar' => 'أنت لست عضواً في هذه المجموعة.'
            ],
            'group_no_permission' => [
                'en' => 'You do not have permission to access this group.',
                'ar' => 'ليس لديك صلاحية لعرض هذه المجموعة.'
            ],
            'group_only_owner' => [
                'en' => 'Only the group owner can perform this action.',
                'ar' => 'يمكن لمالك المجموعة فقط القيام بهذا الإجراء.'
            ],
            'group_status_updated' => [
                'en' => 'Group status updated successfully.',
                'ar' => 'تم تحديث حالة المجموعة بنجاح.'
            ],
            'group_status_update_failed' => [
                'en' => 'Failed to update group status.',
                'ar' => 'فشل تحديث حالة المجموعة.'
            ],
            'group_inactive' => [
                'en' => 'This group is currently inactive.',
                'ar' => 'هذه المجموعة غير نشطة حالياً.'
            ],
            'group_is_active_required' => [
                'en' => 'Group active status is required.',
                'ar' => 'حالة تفعيل المجموعة مطلوبة.'
            ],
            'group_is_active_boolean' => [
                'en' => 'Group active status must be true or false.',
                'ar' => 'يجب أن تكون حالة تفعيل المجموعة صحيحة أو خاطئة.'
            ],
            'group_activates_at_date' => [
                'en' => 'Activation date must be a valid date.',
                'ar' => 'يجب أن يكون تاريخ التفعيل تاريخاً صالحاً.'
            ],
            'group_activates_at_after' => [
                'en' => 'Activation date must be in the future.',
                'ar' => 'يجب أن يكون تاريخ التفعيل في المستقبل.'
            ],

            // Group Members
            'group_joined' => [
                'en' => 'You have successfully joined the group.',
                'ar' => 'تم الانضمام للمجموعة بنجاح.'
            ],
            'group_join_failed' => [
                'en' => 'Failed to join group.',
                'ar' => 'فشل الانضمام للمجموعة.'
            ],
            'group_already_member' => [
                'en' => 'You are already a member of this group.',
                'ar' => 'أنت عضو في هذه المجموعة بالفعل.'
            ],
            'group_left' => [
                'en' => 'You have successfully left the group.',
                'ar' => 'تم مغادرة المجموعة بنجاح.'
            ],
            'group_leave_failed' => [
                'en' => 'Failed to leave group.',
                'ar' => 'فشل مغادرة المجموعة.'
            ],
            'group_owner_cannot_leave' => [
                'en' => 'Owner cannot leave the group. Please delete the group or transfer ownership first.',
                'ar' => 'لا يمكن للمالك مغادرة المجموعة. يرجى حذف المجموعة أو نقل الملكية أولاً.'
            ],
            'group_member_removed' => [
                'en' => 'Member removed from group successfully.',
                'ar' => 'تمت إزالة العضو من المجموعة بنجاح.'
            ],
            'group_member_remove_failed' => [
                'en' => 'Failed to remove member from group.',
                'ar' => 'فشل إزالة العضو.'
            ],
            'group_cannot_remove_owner' => [
                'en' => 'Cannot remove the group owner.',
                'ar' => 'لا يمكن إزالة مالك المجموعة.'
            ],
            'group_members_fetched' => [
                'en' => 'Group members retrieved successfully.',
                'ar' => 'تم جلب أعضاء المجموعة بنجاح.'
            ],
            'group_members_fetch_failed' => [
                'en' => 'Failed to retrieve group members.',
                'ar' => 'فشل جلب أعضاء المجموعة.'
            ],
            'group_members_no_permission' => [
                'en' => 'You do not have permission to view group members.',
                'ar' => 'ليس لديك صلاحية لعرض أعضاء هذه المجموعة.'
            ],
            'group_member_not_found' => [
                'en' => 'Group member not found.',
                'ar' => 'العضو غير موجود في هذه المجموعة.'
            ],
            'group_alert_acknowledged' => [
                'en' => 'Alert acknowledged successfully.',
                'ar' => 'تم تأكيد استلام التنبيه بنجاح.'
            ],
            'group_alert_acknowledge_failed' => [
                'en' => 'Failed to acknowledge alert.',
                'ar' => 'فشل تأكيد استلام التنبيه.'
            ],

            // Invite Codes
            'group_invite_fetched' => [
                'en' => 'Invite details retrieved successfully.',
                'ar' => 'تم جلب معلومات الدعوة بنجاح.'
            ],
            'group_invite_invalid' => [
                'en' => 'Invalid or expired invite code.',
                'ar' => 'رمز الدعوة غير صحيح أو منتهي الصلاحية.'
            ],
            'group_invite_code_required' => [
                'en' => 'Invite code is required.',
                'ar' => 'رمز الدعوة مطلوب.'
            ],

            // Location Tracking
            'location_updated' => [
                'en' => 'Location updated successfully.',
                'ar' => 'تم تحديث الموقع بنجاح.'
            ],
            'location_update_failed' => [
                'en' => 'Failed to update location.',
                'ar' => 'فشل تحديث الموقع.'
            ],
            'latitude_required' => [
                'en' => 'Latitude is required.',
                'ar' => 'خط العرض مطلوب.'
            ],
            'latitude_invalid' => [
                'en' => 'Latitude must be between -90 and 90.',
                'ar' => 'خط العرض يجب أن يكون بين -90 و 90.'
            ],
            'longitude_required' => [
                'en' => 'Longitude is required.',
                'ar' => 'خط الطول مطلوب.'
            ],
            'longitude_invalid' => [
                'en' => 'Longitude must be between -180 and 180.',
                'ar' => 'خط الطول يجب أن يكون بين -180 و 180.'
            ],

            // SOS Alerts
            'sos_sent' => [
                'en' => 'SOS alert sent successfully.',
                'ar' => 'تم إرسال إشارة SOS بنجاح.'
            ],
            'sos_send_failed' => [
                'en' => 'Failed to send SOS alert.',
                'ar' => 'فشل إرسال إشارة SOS.'
            ],
            'sos_resolved' => [
                'en' => 'SOS alert resolved successfully.',
                'ar' => 'تم إغلاق إشارة SOS.'
            ],
            'sos_resolve_failed' => [
                'en' => 'Failed to resolve SOS alert.',
                'ar' => 'فشل إغلاق إشارة SOS.'
            ],
            'sos_not_found' => [
                'en' => 'SOS alert not found.',
                'ar' => 'إشارة SOS غير موجودة.'
            ],
            'sos_no_permission' => [
                'en' => 'You do not have permission to resolve this SOS alert.',
                'ar' => 'ليس لديك صلاحية.'
            ],
            'sos_message_max' => [
                'en' => 'SOS message must not exceed 500 characters.',
                'ar' => 'رسالة SOS يجب أن لا تتجاوز 500 حرف.'
            ],

            // Group Validation
            'group_name_required' => [
                'en' => 'Group name is required.',
                'ar' => 'اسم المجموعة مطلوب.'
            ],
            'group_name_max' => [
                'en' => 'Group name must not exceed 255 characters.',
                'ar' => 'اسم المجموعة يجب أن لا يتجاوز 255 حرف.'
            ],
            'group_description_max' => [
                'en' => 'Group description must not exceed 1000 characters.',
                'ar' => 'وصف المجموعة يجب أن لا يتجاوز 1000 حرف.'
            ],
            'group_safety_radius_min' => [
                'en' => 'Safety radius must be at least 10 meters.',
                'ar' => 'نطاق الأمان يجب أن يكون 10 متر على الأقل.'
            ],
            'group_safety_radius_max' => [
                'en' => 'Safety radius must not exceed 5000 meters.',
                'ar' => 'نطاق الأمان يجب أن لا يتجاوز 5000 متر.'
            ],

            'reminders_fetched' => [
                'en' => 'Reminders retrieved successfully.',
                'ar' => 'تم جلب التذكيرات بنجاح.'
            ],
            'reminder_created' => [
                'en' => 'Reminder created successfully.',
                'ar' => 'تم إنشاء التذكير بنجاح.'
            ],
            'reminder_updated' => [
                'en' => 'Reminder updated successfully.',
                'ar' => 'تم تحديث التذكير بنجاح.'
            ],
            'reminder_deleted' => [
                'en' => 'Reminder deleted successfully.',
                'ar' => 'تم حذف التذكير بنجاح.'
            ],
            'reminder_fetched' => [
                'en' => 'Reminder retrieved successfully.',
                'ar' => 'تم جلب التذكير بنجاح.'
            ],
            'reminder_not_found' => [
                'en' => 'Reminder not found.',
                'ar' => 'التذكير غير موجود.'
            ],
            'reminder_fetch_failed' => [
                'en' => 'Failed to retrieve reminders.',
                'ar' => 'فشل جلب التذكيرات.'
            ],
            'reminder_create_failed' => [
                'en' => 'Failed to create reminder.',
                'ar' => 'فشل إنشاء التذكير.'
            ],
            'reminder_update_failed' => [
                'en' => 'Failed to update reminder.',
                'ar' => 'فشل تحديث التذكير.'
            ],
            'reminder_delete_failed' => [
                'en' => 'Failed to delete reminder.',
                'ar' => 'فشل حذف التذكير.'
            ],

            // Items System Messages
            'items_categories_fetched' => [
                'en' => 'Item categories retrieved successfully.',
                'ar' => 'تم جلب فئات العناصر بنجاح.'
            ],
            'items_categories_fetch_failed' => [
                'en' => 'Failed to retrieve item categories.',
                'ar' => 'فشل جلب فئات العناصر.'
            ],
            'items_fetched' => [
                'en' => 'Items retrieved successfully.',
                'ar' => 'تم جلب العناصر بنجاح.'
            ],
            'items_fetch_failed' => [
                'en' => 'Failed to retrieve items.',
                'ar' => 'فشل جلب العناصر.'
            ],
            'item_fetched' => [
                'en' => 'Item retrieved successfully.',
                'ar' => 'تم جلب العنصر بنجاح.'
            ],
            'item_fetch_failed' => [
                'en' => 'Failed to retrieve item.',
                'ar' => 'فشل جلب العنصر.'
            ],
            'item_not_found' => [
                'en' => 'Item not found.',
                'ar' => 'العنصر غير موجود.'
            ],
            'category_id_required' => [
                'en' => 'Category ID is required.',
                'ar' => 'معرف الفئة مطلوب.'
            ],
            'category_not_found' => [
                'en' => 'Category not found.',
                'ar' => 'الفئة غير موجودة.'
            ],

            // Travel Bag System Messages
            'travel_bag_fetched' => [
                'en' => 'Travel bag retrieved successfully.',
                'ar' => 'تم جلب حقيبة السفر بنجاح.'
            ],
            'travel_bag_fetched_with_name' => [
                'en' => 'Travel bag details for :bag_name retrieved successfully.',
                'ar' => 'تم جلب تفاصيل :bag_name بنجاح.'
            ],
            'travel_bags_fetched' => [
                'en' => 'All travel bags retrieved successfully.',
                'ar' => 'تم جلب جميع حقائب السفر بنجاح.'
            ],
            'bags_retrieved' => [
                'en' => 'Bags retrieved successfully',
                'ar' => 'تم جلب الحقائب بنجاح'
            ],
            'bag_retrieved' => [
                'en' => 'Bag retrieved successfully',
                'ar' => 'تم جلب الحقيبة بنجاح'
            ],
            'bag_created' => [
                'en' => 'Bag created successfully',
                'ar' => 'تم إنشاء الحقيبة بنجاح'
            ],
            'bag_updated' => [
                'en' => 'Bag updated successfully',
                'ar' => 'تم تحديث الحقيبة بنجاح'
            ],
            'bag_deleted' => [
                'en' => 'Bag deleted successfully',
                'ar' => 'تم حذف الحقيبة بنجاح'
            ],
            'bag_create_failed' => [
                'en' => 'Failed to create bag',
                'ar' => 'فشل في إنشاء الحقيبة'
            ],
            'bag_update_failed' => [
                'en' => 'Failed to update bag',
                'ar' => 'فشل في تحديث الحقيبة'
            ],
            'bag_delete_failed' => [
                'en' => 'Failed to delete bag',
                'ar' => 'فشل في حذف الحقيبة'
            ],
            'item_added' => [
                'en' => 'Item added successfully',
                'ar' => 'تمت إضافة الغرض بنجاح'
            ],
            'item_updated' => [
                'en' => 'Item updated successfully',
                'ar' => 'تم تحديث الغرض بنجاح'
            ],
            'item_deleted' => [
                'en' => 'Item deleted successfully',
                'ar' => 'تم حذف الغرض بنجاح'
            ],
            'item_packed_updated' => [
                'en' => 'Item packed status updated',
                'ar' => 'تم تحديث حالة التحزيم'
            ],
            'item_add_failed' => [
                'en' => 'Failed to add item',
                'ar' => 'فشل في إضافة الغرض'
            ],
            'item_update_failed' => [
                'en' => 'Failed to update item',
                'ar' => 'فشل في تحديث الغرض'
            ],
            'item_delete_failed' => [
                'en' => 'Failed to delete item',
                'ar' => 'فشل في حذف الغرض'
            ],
            'item_packed_toggle_failed' => [
                'en' => 'Failed to toggle packed status',
                'ar' => 'فشل في تغيير حالة التحزيم'
            ],
            'travel_bag_fetch_failed' => [
                'en' => 'Failed to retrieve travel bag.',
                'ar' => 'فشل جلب حقيبة السفر.'
            ],
            'travel_bag_not_found' => [
                'en' => 'Travel bag not found.',
                'ar' => 'حقيبة السفر غير موجودة.'
            ],
            'travel_bag_weight_updated' => [
                'en' => 'Maximum weight updated successfully.',
                'ar' => 'تم تحديث الوزن الأقصى بنجاح.'
            ],
            'travel_bag_weight_update_failed' => [
                'en' => 'Failed to update maximum weight.',
                'ar' => 'فشل تحديث الوزن الأقصى.'
            ],
            'item_added_to_bag' => [
                'en' => 'Item added to bag successfully.',
                'ar' => 'تمت إضافة العنصر إلى الحقيبة بنجاح.'
            ],
            'item_added_to_bag_with_name' => [
                'en' => 'Item added to :bag_name successfully.',
                'ar' => 'تمت إضافة العنصر إلى :bag_name بنجاح.'
            ],
            'cannot_add_more_weight_exceeded' => [
                'en' => 'Cannot add more. Maximum weight limit exceeded.',
                'ar' => 'لا يمكنك إضافة المزيد. تم تجاوز الحد الأقصى للوزن.'
            ],
            'item_add_to_bag_failed' => [
                'en' => 'Failed to add item to bag.',
                'ar' => 'فشل إضافة العنصر إلى الحقيبة.'
            ],
            'item_removed_from_bag' => [
                'en' => 'Item removed from bag successfully.',
                'ar' => 'تمت إزالة العنصر من الحقيبة بنجاح.'
            ],
            'item_removed_from_bag_with_name' => [
                'en' => 'Item removed from :bag_name successfully.',
                'ar' => 'تمت إزالة العنصر من :bag_name بنجاح.'
            ],
            'quantity_exceeds_available' => [
                'en' => 'Quantity to remove exceeds available quantity.',
                'ar' => 'الكمية المراد إزالتها تتجاوز الكمية المتاحة.'
            ],
            'item_remove_from_bag_failed' => [
                'en' => 'Failed to remove item from bag.',
                'ar' => 'فشل إزالة العنصر من الحقيبة.'
            ],
            'item_quantity_updated' => [
                'en' => 'Item quantity updated successfully.',
                'ar' => 'تم تحديث كمية العنصر بنجاح.'
            ],
            'item_quantity_updated_with_name' => [
                'en' => 'Item quantity updated in :bag_name successfully.',
                'ar' => 'تم تحديث كمية العنصر في :bag_name بنجاح.'
            ],
            'item_quantity_update_failed' => [
                'en' => 'Failed to update item quantity.',
                'ar' => 'فشل تحديث كمية العنصر.'
            ],
            'travel_bag_items_fetched' => [
                'en' => 'Travel bag items retrieved successfully.',
                'ar' => 'تم جلب عناصر حقيبة السفر بنجاح.'
            ],
            'travel_bag_items_fetch_failed' => [
                'en' => 'Failed to retrieve travel bag items.',
                'ar' => 'فشل جلب عناصر حقيبة السفر.'
            ],
            'bag_item_not_found' => [
                'en' => 'Item not found in bag.',
                'ar' => 'العنصر غير موجود في الحقيبة.'
            ],
            'bag_type_not_found' => [
                'en' => 'Bag type not found.',
                'ar' => 'نوع الحقيبة غير موجود.'
            ],
            'bag_type_id_required' => [
                'en' => 'Bag type ID is required.',
                'ar' => 'معرف نوع الحقيبة مطلوب.'
            ],

            // Travel Bag Validation Messages
            'max_weight_required' => [
                'en' => 'Maximum weight is required.',
                'ar' => 'الوزن الأقصى مطلوب.'
            ],
            'max_weight_numeric' => [
                'en' => 'Maximum weight must be a number.',
                'ar' => 'يجب أن يكون الوزن الأقصى رقماً.'
            ],
            'max_weight_min' => [
                'en' => 'Maximum weight must be at least 0.',
                'ar' => 'يجب أن يكون الوزن الأقصى على الأقل 0.'
            ],
            'weight_unit_invalid' => [
                'en' => 'Weight unit must be either kg or lb.',
                'ar' => 'يجب أن تكون وحدة الوزن إما kg أو lb.'
            ],
            'item_id_required' => [
                'en' => 'Item ID is required.',
                'ar' => 'معرف العنصر مطلوب.'
            ],
            'quantity_integer' => [
                'en' => 'Quantity must be an integer.',
                'ar' => 'يجب أن تكون الكمية رقماً صحيحاً.'
            ],
            'quantity_min' => [
                'en' => 'Quantity must be at least 1.',
                'ar' => 'يجب أن تكون الكمية على الأقل 1.'
            ],
            'quantity_required' => [
                'en' => 'Quantity is required.',
                'ar' => 'الكمية مطلوبة.'
            ],
            'custom_weight_numeric' => [
                'en' => 'Custom weight must be a number.',
                'ar' => 'يجب أن يكون الوزن المخصص رقماً.'
            ],
            'custom_weight_min' => [
                'en' => 'Custom weight must be at least 0.',
                'ar' => 'يجب أن يكون الوزن المخصص على الأقل 0.'
            ],
            'bag_weight_exceeded' => [
                'en' => 'Cannot add item. Maximum weight limit exceeded for',
                'ar' => 'لا يمكن إضافة العنصر. تم تجاوز الحد الأقصى للوزن في'
            ],
            'bag_type_name' => [
                'en' => 'Bag Type',
                'ar' => 'نوع الحقيبة'
            ],
            'current_weight' => [
                'en' => 'Current weight',
                'ar' => 'الوزن الحالي'
            ],
            'max_weight' => [
                'en' => 'Maximum weight',
                'ar' => 'الوزن الأقصى'
            ],

            // Banner System Messages
            'banners_fetched' => [
                'en' => 'Banners retrieved successfully.',
                'ar' => 'تم جلب البانرات بنجاح.'
            ],
            'banner_fetched' => [
                'en' => 'Banner retrieved successfully.',
                'ar' => 'تم جلب البانر بنجاح.'
            ],
            'banner_not_found' => [
                'en' => 'Banner not found.',
                'ar' => 'البانر غير موجود.'
            ],
            'banner_missing_header' => [
                'en' => 'Missing Accept-Country header.',
                'ar' => 'رأس Accept-Country مفقود.'
            ],
            'banner_created' => [
                'en' => 'Banner created successfully.',
                'ar' => 'تم إنشاء البانر بنجاح.'
            ],
            'banner_updated' => [
                'en' => 'Banner updated successfully.',
                'ar' => 'تم تحديث البانر بنجاح.'
            ],
            'banner_deleted' => [
                'en' => 'Banner deleted successfully.',
                'ar' => 'تم حذف البانر بنجاح.'
            ],

            // Digital Directory Messages
            'categories_fetched' => [
                'en' => 'Categories retrieved successfully.',
                'ar' => 'تم جلب التصنيفات بنجاح.'
            ],
            'category_fetched' => [
                'en' => 'Category retrieved successfully.',
                'ar' => 'تم جلب التصنيف بنجاح.'
            ],
            'category_not_found' => [
                'en' => 'Category not found.',
                'ar' => 'التصنيف غير موجود.'
            ],
            'category_apps_fetched' => [
                'en' => 'Category apps retrieved successfully.',
                'ar' => 'تم جلب تطبيقات التصنيفات بنجاح.'
            ],
            'category_app_fetched' => [
                'en' => 'Category app retrieved successfully.',
                'ar' => 'تم جلب تطبيق التصنيف بنجاح.'
            ],
            'category_app_not_found' => [
                'en' => 'Category app not found.',
                'ar' => 'تطبيق التصنيف غير موجود.'
            ],
            'country_code_required' => [
                'en' => 'Accept-Country header is required.',
                'ar' => 'رأس Accept-Country مطلوب.'
            ],
            'category_id_required' => [
                'en' => 'Category ID is required as query parameter.',
                'ar' => 'معرف التصنيف مطلوب كمعامل في الاستعلام.'
            ],

            // Geographical Guide Messages
            'geographical_guide_created' => [
                'en' => 'Geographical guide created successfully.',
                'ar' => 'تم إنشاء الدليل الجغرافي بنجاح.'
            ],
            'geographical_guides_fetched' => [
                'en' => 'Geographical guides fetched successfully.',
                'ar' => 'تم جلب الأدلة الجغرافية بنجاح.'
            ],

            // Account Management
            'account_deleted' => [
                'en' => 'Account deleted successfully.',
                'ar' => 'تم حذف الحساب بنجاح.'
            ],
            'unauthorized' => [
                'en' => 'Unauthorized access.',
                'ar' => 'وصول غير مصرح به.'
            ],

            // User Notifications Inbox
            'user_notifications_fetched' => [
                'en' => 'Notifications retrieved successfully.',
                'ar' => 'تم جلب الإشعارات بنجاح.'
            ],
            'user_notifications_unread_count_fetched' => [
                'en' => 'Unread notifications count retrieved successfully.',
                'ar' => 'تم جلب عدد الإشعارات غير المقروءة بنجاح.'
            ],
            'user_notification_marked_read' => [
                'en' => 'Notification marked as read.',
                'ar' => 'تم تحديد الإشعار كمقروء.'
            ],
            'user_notifications_marked_all_read' => [
                'en' => 'All notifications marked as read.',
                'ar' => 'تم تحديد جميع الإشعارات كمقروءة.'
            ],
            'user_notification_deleted' => [
                'en' => 'Notification deleted successfully.',
                'ar' => 'تم حذف الإشعار بنجاح.'
            ],
            'user_notifications_deleted' => [
                'en' => 'All notifications deleted successfully.',
                'ar' => 'تم حذف جميع الإشعارات بنجاح.'
            ],
            'user_notification_not_found' => [
                'en' => 'Notification not found.',
                'ar' => 'الإشعار غير موجود.'
            ],

        ];

        return $messages[$key][$locale] ?? $messages[$key]['en'] ?? $key;
    }
}
