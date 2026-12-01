import { useLocale } from './locale'

const copy = {
  en: {
    delivery: 'Vehicle delivery', collection: 'Return collection', branchPickup: 'Pick up at the branch', branchReturn: 'Return to the branch',
    address: 'Street address', postcode: 'Postal code', zone: 'Service zone', pickupDetails: 'Delivery and collection', only: 'Delivery or collection',
    dispatch: 'Record departure for delivery', recover: 'Record vehicle back at branch', collect: 'Record collection', dispatched: 'Left the branch',
    collected: 'Collected at address', odometer: 'Odometer (km)', energy: 'Fuel or battery (%)', condition: 'Condition at collection',
    acknowledged: 'Customer acknowledged the collection record', recorded: 'Transport recorded.',
    admin: 'Delivery zones', intro: 'Set fixed delivery and collection fees for an agency’s postal area.',
    branch: 'Branch', name: 'Zone name', prefix: 'Postal code prefix', minutes: 'Travel time (minutes)', active: 'Active zone',
    deliveryFee: 'Delivery fee', collectionFee: 'Collection fee', feeHint: 'Leave a fee blank to disable that service. Enter 0 for a free service.',
    add: 'Add zone', edit: 'Edit zone', save: 'Save zone', cancel: 'Cancel', unavailable: 'Disabled', none: 'No delivery zones configured.',
  },
  fr: {
    delivery: 'Livraison du véhicule', collection: 'Collecte au retour', branchPickup: 'Retrait en agence', branchReturn: 'Retour en agence',
    address: 'Adresse', postcode: 'Code postal', zone: 'Zone de service', pickupDetails: 'Livraison et collecte', only: 'Livraison ou collecte',
    dispatch: 'Enregistrer le départ pour livraison', recover: 'Enregistrer le retour du véhicule en agence', collect: 'Enregistrer la collecte',
    dispatched: 'Départ de l’agence', collected: 'Collecté à l’adresse', odometer: 'Kilométrage (km)', energy: 'Carburant ou batterie (%)',
    condition: 'État lors de la collecte', acknowledged: 'Le client a reconnu le relevé de collecte', recorded: 'Transport enregistré.',
    admin: 'Zones de livraison', intro: 'Définissez les tarifs fixes de livraison et de collecte par zone postale.',
    branch: 'Agence', name: 'Nom de la zone', prefix: 'Préfixe du code postal', minutes: 'Temps de trajet (minutes)', active: 'Zone active',
    deliveryFee: 'Frais de livraison', collectionFee: 'Frais de collecte', feeHint: 'Laissez un tarif vide pour désactiver le service. Saisissez 0 pour un service gratuit.',
    add: 'Ajouter une zone', edit: 'Modifier la zone', save: 'Enregistrer la zone', cancel: 'Annuler', unavailable: 'Désactivé', none: 'Aucune zone de livraison configurée.',
  },
  ar: {
    delivery: 'توصيل المركبة', collection: 'استلام المركبة عند الإرجاع', branchPickup: 'الاستلام من الفرع', branchReturn: 'الإرجاع إلى الفرع',
    address: 'عنوان الشارع', postcode: 'الرمز البريدي', zone: 'منطقة الخدمة', pickupDetails: 'التوصيل والاستلام', only: 'التوصيل أو الاستلام',
    dispatch: 'تسجيل خروج المركبة للتوصيل', recover: 'تسجيل عودة المركبة إلى الفرع', collect: 'تسجيل الاستلام',
    dispatched: 'غادرت الفرع', collected: 'تم الاستلام من العنوان', odometer: 'عداد المسافة (كم)', energy: 'الوقود أو البطارية (%)',
    condition: 'حالة المركبة عند الاستلام', acknowledged: 'أقرّ العميل بسجل الاستلام', recorded: 'تم تسجيل النقل.',
    admin: 'مناطق التوصيل', intro: 'حدد رسوم التوصيل والاستلام الثابتة بحسب منطقة الرمز البريدي.',
    branch: 'الفرع', name: 'اسم المنطقة', prefix: 'بادئة الرمز البريدي', minutes: 'مدة التنقل (دقيقة)', active: 'منطقة نشطة',
    deliveryFee: 'رسوم التوصيل', collectionFee: 'رسوم الاستلام', feeHint: 'اترك الرسوم فارغة لتعطيل الخدمة. أدخل 0 للخدمة المجانية.',
    add: 'إضافة منطقة', edit: 'تعديل المنطقة', save: 'حفظ المنطقة', cancel: 'إلغاء', unavailable: 'معطّل', none: 'لم تُضبط مناطق التوصيل.',
  },
}

export function useTransportCopy() {
  return copy[useLocale().locale]
}
