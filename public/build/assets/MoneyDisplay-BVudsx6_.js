import{c as h}from"./createLucideIcon-Du1EuEfH.js";import{j as c}from"./client-B7PO7Skk.js";import{p as l}from"./local-DmBptTF_.js";import{u as m}from"./index-kgr6u-pR.js";/**
 * @license lucide-react v0.545.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const y=[["rect",{width:"8",height:"4",x:"8",y:"2",rx:"1",ry:"1",key:"tgr4d6"}],["path",{d:"M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2",key:"116196"}],["path",{d:"M12 11h4",key:"1jrz19"}],["path",{d:"M12 16h4",key:"n85exb"}],["path",{d:"M8 11h.01",key:"1dfujw"}],["path",{d:"M8 16h.01",key:"18s6g9"}]],k=h("clipboard-list",y);/**
 * @license lucide-react v0.545.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const u=[["path",{d:"M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z",key:"1rqfz7"}],["path",{d:"M14 2v4a2 2 0 0 0 2 2h4",key:"tnqrlb"}],["path",{d:"M10 9H8",key:"b1mrlr"}],["path",{d:"M16 13H8",key:"t4e002"}],["path",{d:"M16 17H8",key:"z1uh3a"}]],g=h("file-text",u);function $({amount:t,currency:p,decimals:d,className:e=""}){const{currency:a}=m().props;if(t===null)return c.jsx("span",{className:e,title:"Not shown for your role",children:"—"});const o=p??a?.symbol??"",r=d??a?.decimals??2,s=Number(t??0),i=s<0,n=Math.abs(s).toLocaleString(l(),{minimumFractionDigits:r,maximumFractionDigits:r});return c.jsx("span",{className:`tabular-nums ${i?"text-red-600":""} ${e}`,children:i?`(${o}${n})`:`${o}${n}`})}export{k as C,g as F,$ as M};
