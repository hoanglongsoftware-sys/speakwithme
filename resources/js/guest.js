const key = 'speakwithme-guest-v1';
let state;
let enabled = false;
const initial = () => ({children:[{id:'guest',name:'Hồ sơ trên thiết bị',voice_rate:.9}],favorites:{},cards:[],schedule:[],activities:[]});
function read(){
    if(state) return state;
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if(saved && Array.isArray(saved.children) && saved.children.length && Array.isArray(saved.cards) && Array.isArray(saved.schedule) && Array.isArray(saved.activities) && saved.favorites && typeof saved.favorites === 'object') state = saved;
    } catch {}
    return state ||= initial();
}
function save(next){
    try { localStorage.setItem(key,JSON.stringify(next)); }
    catch { throw new Error('Không lưu được trên thiết bị. Kiểm tra dung lượng hoặc quyền lưu của trình duyệt.'); }
    state = next;
}
export function guestMode(value){enabled=value;}
export function guestWorkspace(data,id){
    const local=read();
    return {...data,user:{name:'Khách',role:'guest'},children:local.children,ownCards:local.cards.filter(c=>String(c.child_id)===String(id)),cards:[...data.cards,...local.cards.filter(c=>String(c.child_id)===String(id))],favorites:local.favorites[id]||[]};
}
export async function guestRequest(path,method,body,remote){
    if(!enabled || !/^(children(?:\/|$)|cards(?:\/|$))/.test(path))return {handled:false};
    const next=structuredClone(read());
    const [pathname,query]=path.split('?');
    const parts=pathname.split('/');
    let result;
    if(parts[0]==='cards'){
        const input=body instanceof FormData?Object.fromEntries(body):body;
        if(['image','audio'].some(k=>input[k] instanceof File && input[k].size))throw new Error('Hãy đăng nhập để tải ảnh hoặc âm thanh lên và gửi duyệt.');
        const profile=next.children.find(c=>String(c.id)===String(input.child_id));
        if(!profile)throw new Error('Hãy chọn hồ sơ trên thiết bị.');
        const id=parts[1]||crypto.randomUUID();
        const item={id,child_id:profile.id,category_id:Number(input.category_id),label:input.label,spoken:input.spoken,icon:input.icon,status:'local'};
        next.cards=next.cards.filter(c=>String(c.id)!==id);next.cards.push(item);result={id};
    }else if(parts.length===1){
        const id=crypto.randomUUID();next.children.push({id,name:body.name,voice_rate:Number(body.voice_rate)});result={id};
    }else{
        const id=parts[1],profile=next.children.find(c=>String(c.id)===id);
        if(!profile)throw new Error('Không tìm thấy hồ sơ trên thiết bị.');
        const area=parts[2];
        if(!area)Object.assign(profile,{name:body.name,voice_rate:Number(body.voice_rate)});
        else if(area==='favorites'){
            const card=/^\d+$/.test(parts[3])?Number(parts[3]):parts[3];
            next.favorites[id]=(next.favorites[id]||[]).filter(c=>c!==card);
            if(body.enabled)next.favorites[id].push(card);
        }else if(area==='schedule'){
            if(method==='GET')return {handled:true,value:next.schedule.filter(s=>s.child_id===id&&s.day===new URLSearchParams(query).get('day')).sort((a,b)=>a.at.localeCompare(b.at))};
            if(method==='POST'){const item={...body,id:crypto.randomUUID(),child_id:id,done:false};next.schedule.push(item);result={id:item.id};}
            else if(method==='DELETE')next.schedule=next.schedule.filter(s=>!(s.id===parts[3]&&s.child_id===id));
            else {const item=next.schedule.find(s=>s.id===parts[3]&&s.child_id===id);if(item)item.done=body.done;}
        }else if(area==='speech'||area==='lessons'){
            result=area==='lessons'?await remote('public/lessons/'+parts[3]+'/attempts','POST',body):undefined;
            next.activities.push({id:crypto.randomUUID(),child_id:id,kind:area==='speech'?'speech':'lesson',success:result?.correct,created_at:new Date().toISOString()});
            next.activities=next.activities.slice(-1000);
        }else if(area==='progress'){
            const history=next.activities.filter(a=>a.child_id===id).reverse();
            const recent=history.filter(a=>Date.parse(a.created_at)>=Date.now()-7*86400000);
            return {handled:true,value:{speech:recent.filter(a=>a.kind==='speech').length,practice:recent.filter(a=>a.kind==='lesson').length,correct:recent.filter(a=>a.success).length,history:history.slice(0,50)}};
        }else throw new Error('Chức năng này cần tài khoản.');
    }
    save(next);
    return {handled:true,value:result};
}
