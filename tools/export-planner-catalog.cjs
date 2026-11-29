// One-time migration source. The running application reads the database only.
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const root=path.join(__dirname,'..'),context={window:{}};vm.createContext(context);
for(const name of ['data','profiles','crops'])vm.runInContext(fs.readFileSync(path.join(root,'public/planner-assets',name+'.js'),'utf8'),context);
fs.writeFileSync(path.join(root,'database/planner-seed.json'),JSON.stringify(context.window.VEGETABLE_CROPS,null,2)+'\n');
