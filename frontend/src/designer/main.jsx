import { createRoot } from 'react-dom/client'
import Designer from './Designer'
import './designer.css'

const root = document.getElementById('designer')
if (window.DZ) createRoot(root).render(<Designer boot={window.DZ} />)
else root.textContent = 'Open the designer from the store admin.'
