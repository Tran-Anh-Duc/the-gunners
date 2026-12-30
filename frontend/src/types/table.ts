export interface TableAction {
  key: string
  label: string
  type?: 'primary' | 'danger' | 'info' | 'warning' | 'success'
}

export type TableCellValue = string | number | boolean | null | undefined

export type TableFormatter = (
  row: object,
  column: TableColumn,
  cellValue: unknown,
  index: number,
) => TableCellValue

export interface TableColumn {
  key?: string
  prop?: string
  label: string
  width?: number | string
  minWidth?: number | string
  align?: 'left' | 'center' | 'right'
  fixed?: boolean | 'left' | 'right'
  formatter?: TableFormatter
  type?: 'actions'
  actions?: TableAction[]
}

