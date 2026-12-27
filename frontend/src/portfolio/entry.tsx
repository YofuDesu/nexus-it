import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router'
import Portfolio from './Portfolio'
import './portfolio.css'

createRoot(document.getElementById('root')!).render(
  <BrowserRouter>
    <Portfolio />
  </BrowserRouter>,
)
