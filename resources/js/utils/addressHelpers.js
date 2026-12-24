import { formatStructuredAddress } from '@/lib/addressFormatting';
export const TYPES = [{ value: 'home', label: 'Home' }, { value: 'office', label: 'Office' }, { value: 'other', label: 'Other' }];
export const typeLabel = (value) => TYPES.find((type) => type.value === value)?.label || 'Other';
export const resolveAddressDisplay = (address) => address?.full_address || formatStructuredAddress({ street_address: address?.street_address, barangay: address?.barangay, city: address?.city, region: address?.region, postal_code: address?.postal_code });