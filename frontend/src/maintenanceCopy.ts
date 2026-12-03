export const maintenanceKinds = ['service', 'repair', 'oil', 'tires', 'battery', 'bicycle', 'inspection', 'cleaning', 'accident', 'insurance'] as const
export type MaintenanceKind = typeof maintenanceKinds[number]

export const maintenanceKindNames = {
  en: ['Scheduled service', 'Repair', 'Oil change', 'Tire service', 'Battery service', 'Bicycle maintenance', 'Technical inspection', 'Cleaning', 'Accident repair', 'Insurance repair'],
  fr: ['Entretien planifié', 'Réparation', 'Vidange', 'Pneumatiques', 'Batterie', 'Entretien vélo', 'Contrôle technique', 'Nettoyage', 'Réparation après accident', 'Réparation assurance'],
  ar: ['صيانة مجدولة', 'إصلاح', 'تغيير الزيت', 'صيانة الإطارات', 'صيانة البطارية', 'صيانة الدراجة', 'فحص تقني', 'تنظيف', 'إصلاح بعد حادث', 'إصلاح تأميني'],
}
