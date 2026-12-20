import Preloader from "@/skote/Preloader";
import SkoteShell from "@/skote/SkoteShell";
import { supervisorMenu } from "@/skote/menus";
import api from "@/lib/api";
import { useEffect, useState } from "react";


const SupervisorAppLayout: React.FC = () => {
  const [isSupervisorAuthenticated, setIsSupervisorAuthenticated] = useState<
    boolean | null
  >(true);

  useEffect(() => {
    const checkAuth = async () => {
      try {
        const token = localStorage.getItem("supervisor-token");

        if (!token) {
          setIsSupervisorAuthenticated(false);
          if (window.location.pathname.startsWith("/supervisor")) {
            window.location.href = "/supervisor/signin";
          }
          return;
        }

        const res = await api.post(
          `/api/auth`,
          {},
          {
            
          }
        );

        // console.log(
        //   res,
        //   "------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------"
        // );

        if (res.status === 200) {
          setIsSupervisorAuthenticated(true);
          // redirect only if logged in but not already on an admin page
          if (window.location.pathname === "/supervisor/signin") {
            window.location.href = "/supervisor";
          }
        } else {
          setIsSupervisorAuthenticated(false);
          window.location.href = "/supervisor/signin";
        }
      } catch (err) {
        console.error("Auth check failed:", err);
        setIsSupervisorAuthenticated(false);
        window.location.href = "/supervisor/signin";
      }
    };

    checkAuth();
  }, []);

  if (isSupervisorAuthenticated === null || !isSupervisorAuthenticated) {
    return (
      <Preloader />
    );
  }

  return (
    <SkoteShell area="supervisor" menu={supervisorMenu} />
  );
};

export default SupervisorAppLayout;
