export type WarehouseDocumentAction = 'confirm' | 'cancel'

export const warehouseDocumentActionPath = (
  id: number,
  action: WarehouseDocumentAction,
): string => `warehouse-documents/${id}/${action}`
