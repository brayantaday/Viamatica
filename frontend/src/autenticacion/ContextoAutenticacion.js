import { createContext, useContext } from 'react'

export const ContextoAutenticacion = createContext(null)

export function useAutenticacion() {
  return useContext(ContextoAutenticacion)
}
